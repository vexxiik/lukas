"""Copy the audited TiDB schema into an empty PostgreSQL database and compare every row."""

import argparse
import csv
from datetime import date, datetime, timezone
import gzip
import os
from pathlib import Path
import re
import ssl
import sys

import certifi
import psycopg
from psycopg import sql
import pymysql
import sqlglot
from sqlglot import exp


COLUMNS = (
    "id", "name", "email", "phone", "start_date", "end_date", "status",
    "verification_token", "created_at",
)
SOURCE_TYPES = {
    "id": ("int",),
    "name": ("varchar(255)",),
    "email": ("varchar(255)",),
    "phone": ("varchar(50)",),
    "start_date": ("date",),
    "end_date": ("date",),
    "status": ("enum('unverified','pending','approved','rejected')",),
    "verification_token": ("varchar(255)",),
    "created_at": ("timestamp", "timestamp(0)"),
}

def normalized_rows(rows):
    return sorted([
        (int(row[0]), *row[1:4], date.fromisoformat(row[4]), date.fromisoformat(row[5]),
         *row[6:8], datetime.fromisoformat(row[8]).replace(tzinfo=timezone.utc) if row[8] is not None else None)
        for row in rows
    ], key=lambda row: row[0])


def dump_statements(path):
    with gzip.open(path, "rt", encoding="utf-8") as stream:
        statements = sqlglot.parse(stream.read(), read="mysql")
    return [statement for statement in statements if statement is not None and not isinstance(statement, exp.Semicolon)]


def read_dump(path, csv_path, null_marker):
    schema = os.environ.get("TIDB_DATABASE", "test")
    prefix = f"{schema}.reservations"
    files = set(path.iterdir())
    database_file = path / f"{schema}-schema-create.sql.gz"
    table_file = path / f"{prefix}-schema.sql.gz"
    data = sorted(file for file in files if re.fullmatch(re.escape(prefix) + r"\.\d+\.sql\.gz", file.name))
    if not data or files != {database_file, table_file, *data}:
        raise ValueError("Source dump files do not match the single-table schema")
    exports = set(csv_path.iterdir())
    csv_data = sorted(file for file in exports if re.fullmatch(re.escape(prefix) + r"\.\d+\.csv\.gz", file.name))
    if not csv_data or exports != {csv_path / database_file.name, csv_path / table_file.name, *csv_data}:
        raise ValueError("Source CSV files do not match the single-table schema")
    for file in database_file, table_file:
        if gzip.decompress(file.read_bytes()) != gzip.decompress((csv_path / file.name).read_bytes()):
            raise ValueError("Source SQL and CSV schemas differ")

    database, = dump_statements(database_file)
    table, = dump_statements(table_file)
    if not isinstance(database, exp.Create) or database.kind != "DATABASE" or database.this.name != schema:
        raise ValueError("Source dump database name differs")
    if not isinstance(table, exp.Create) or table.kind != "TABLE" or table.this.this.name != "reservations":
        raise ValueError("Source dump table name differs")
    columns = [item for item in table.this.expressions if isinstance(item, exp.ColumnDef)]
    keys = [item for item in table.this.expressions if not isinstance(item, exp.ColumnDef)]
    if (len(keys) != 1 or not isinstance(keys[0], exp.PrimaryKey) or
        [key.name for key in keys[0].expressions] != ["id"] or
        tuple(item.name for item in columns) != COLUMNS or any(
            item.kind.sql(dialect="mysql").lower().replace(", ", ",") not in SOURCE_TYPES[item.name]
            for item in columns
        )):
        raise ValueError("Source dump columns, types or keys differ from the migration schema")
    primary = columns[0]
    if not any(isinstance(constraint.kind, exp.AutoIncrementColumnConstraint) for constraint in primary.constraints):
        raise ValueError("Source dump identity configuration differs")
    next_id = next((int(p.this.name) for p in table.args["properties"].expressions
                    if isinstance(p, exp.AutoIncrementProperty)), 1)
    status = next(column for column in columns if column.name == "status")
    status_required = any(isinstance(c.kind, exp.NotNullColumnConstraint) for c in status.constraints)

    values = []
    for file in data:
        for statement in dump_statements(file):
            if (not isinstance(statement, exp.Insert) or statement.this.name != "reservations" or
                not isinstance(statement.this, exp.Table) or not isinstance(statement.expression, exp.Values)):
                raise ValueError("Source dump contains an unexpected data statement")
            for row in statement.expression.expressions:
                if len(row.expressions) != len(COLUMNS) or not all(
                    isinstance(value, (exp.Literal, exp.Null)) for value in row.expressions
                ):
                    raise ValueError("Source dump contains unexpected data expressions")
                values.append(tuple(None if isinstance(value, exp.Null) else value.this for value in row.expressions))

    csv_values = []
    for file in csv_data:
        with gzip.open(file, "rt", encoding="utf-8", newline="") as stream:
            reader = csv.reader(stream, strict=True)
            if tuple(next(reader)) != COLUMNS:
                raise ValueError("Source CSV column order differs")
            csv_values.extend(tuple(None if value == null_marker else value for value in row) for row in reader)
    rows = normalized_rows(values)
    if rows != normalized_rows(csv_values):
        raise ValueError("Source SQL and CSV exports differ")
    return rows, next_id, status_required


def read_source(connection):
    with connection.cursor() as source:
        source.execute("SET SESSION time_zone = '+00:00'")
        source.execute("START TRANSACTION READ ONLY")
        source.execute("SHOW FULL TABLES")
        if source.fetchall() != (("reservations", "BASE TABLE"),):
            raise ValueError("Source contains unexpected tables or views")
        source.execute("SHOW TRIGGERS")
        if source.fetchall():
            raise ValueError("Source contains triggers requiring manual review")
        source.execute("SHOW FULL COLUMNS FROM reservations")
        column_metadata = {row[0]: row for row in source.fetchall()}
        if set(column_metadata) != set(COLUMNS) or any(
            str(column_metadata[name][1]).lower() not in SOURCE_TYPES[name] for name in COLUMNS
        ):
            raise ValueError("Source columns differ from the migration schema")
        if "auto_increment" not in str(column_metadata["id"][6]).lower():
            raise ValueError("Unexpected source identity configuration")
        source.execute("SHOW INDEX FROM reservations")
        indexes = source.fetchall()
        if len(indexes) != 1 or indexes[0][2] != "PRIMARY" or indexes[0][4] != "id":
            raise ValueError("Source contains an index or key requiring schema review")
        source.execute(
            "SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS "
            "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reservations' "
            "AND CONSTRAINT_TYPE <> 'PRIMARY KEY'"
        )
        if source.fetchall():
            raise ValueError("Source contains constraints requiring manual review")
        source.execute(
            "SELECT AUTO_INCREMENT FROM information_schema.TABLES "
            "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reservations'"
        )
        next_id = source.fetchone()[0]
        source.execute("SELECT COUNT(*) FROM reservations")
        count = source.fetchone()[0]
        source.execute("SELECT " + ", ".join(COLUMNS) + " FROM reservations ORDER BY id")
        rows = [
            (*row[:-1], row[-1].replace(tzinfo=timezone.utc) if row[-1] is not None else None)
            for row in source.fetchall()
        ]
        if count != len(rows):
            raise ValueError("Source count changed during extraction")
        return rows, int(next_id or 1), column_metadata["status"][3] == "NO"


def compare(target, rows, next_id):
    count = target.execute("SELECT COUNT(*) FROM public.reservations").fetchone()[0]
    values = target.execute(
        sql.SQL("SELECT {} FROM public.reservations ORDER BY id").format(
            sql.SQL(", ").join(map(sql.Identifier, COLUMNS))
        )
    ).fetchall()
    if count != len(rows) or values != rows:
        raise ValueError("PostgreSQL row count or content differs from the source")
    current, called = target.execute(
        "SELECT last_value, is_called FROM public.reservations_id_seq"
    ).fetchone()
    if int(current) + int(called) != next_id:
        raise ValueError("PostgreSQL identity sequence differs from the expected next identifier")
    return count


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    mode = parser.add_mutually_exclusive_group(required=True)
    mode.add_argument("--copy", action="store_true")
    mode.add_argument("--verify-only", action="store_true")
    parser.add_argument("--dump-dir", type=Path)
    parser.add_argument("--csv-dir", type=Path)
    parser.add_argument("--csv-null-marker")
    args = parser.parse_args()

    if any((args.dump_dir, args.csv_dir, args.csv_null_marker)):
        if not all((args.dump_dir, args.csv_dir, args.csv_null_marker)):
            parser.error("Dump import requires --dump-dir, --csv-dir and --csv-null-marker")
        rows, next_id, status_required = read_dump(args.dump_dir, args.csv_dir, args.csv_null_marker)
    else:
        context = ssl.create_default_context(cafile=certifi.where())
        with pymysql.connect(
            host=os.environ["TIDB_HOST"], port=int(os.environ.get("TIDB_PORT", 4000)),
            user=os.environ["TIDB_USER"], password=os.environ["TIDB_PASSWORD"],
            database=os.environ["TIDB_DATABASE"], charset="utf8mb4",
            ssl=context, connect_timeout=10, read_timeout=30, write_timeout=30,
        ) as source:
            rows, next_id, status_required = read_source(source)

    next_id = max(next_id, max((row[0] for row in rows), default=0) + 1)
    local = os.environ.get("APP_LOCAL") == "1" and os.environ["PGHOST"] == "127.0.0.1"
    with psycopg.connect(
        host=os.environ["PGHOST"], port=int(os.environ.get("PGPORT", 5432)),
        dbname=os.environ["PGDATABASE"], user=os.environ["PGUSER"],
        password=os.environ.get("PGPASSWORD"), connect_timeout=10,
        sslmode="disable" if local else "verify-full", sslrootcert=certifi.where(),
    ) as target:
        target.execute("SET LOCAL TIME ZONE 'UTC'")
        if args.copy:
            target.execute(Path(__file__).with_name("postgresql.sql").read_text(encoding="utf-8"))
            if status_required:
                target.execute("ALTER TABLE public.reservations ALTER COLUMN status SET NOT NULL")
            with target.cursor() as cursor:
                with cursor.copy(
                    "COPY public.reservations (" + ", ".join(COLUMNS) + ") FROM STDIN"
                ) as copy:
                    for row in rows:
                        copy.write_row(row)
            target.execute(
                sql.SQL("ALTER TABLE public.reservations ALTER COLUMN id RESTART WITH {}")
                .format(sql.Literal(next_id))
            )
        count = compare(target, rows, next_id)
    print(f"reservations: source={len(rows)}, target={count}, all columns match, next id={next_id}")


if __name__ == "__main__":
    try:
        main()
    except (KeyError, ValueError, TypeError, AttributeError, OSError, csv.Error, StopIteration,
            pymysql.MySQLError, psycopg.Error, sqlglot.errors.SqlglotError) as error:
        diagnostic = error.sqlstate if isinstance(error, psycopg.Error) else None
        detail = str(error) if isinstance(error, ValueError) and str(error).startswith(
            ("Source ", "Unexpected ", "PostgreSQL ")
        ) else ""
        print(f"Migration stopped: {type(error).__name__} {diagnostic or ''} {detail}".rstrip(), file=sys.stderr)
        sys.exit(1)
