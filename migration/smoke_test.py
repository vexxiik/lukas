"""Check PHP over HTTP with a disposable PostgreSQL database and local SMTP sink."""

import email
from email import policy
from datetime import date, timedelta
from html.parser import HTMLParser
from http.cookiejar import CookieJar
import os
from pathlib import Path
import re
from urllib.error import HTTPError
from urllib.parse import urlencode
from urllib.request import HTTPCookieProcessor, HTTPRedirectHandler, Request, build_opener
from uuid import uuid4


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


class CsrfField(HTMLParser):
    value = None

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        if tag == "input" and attrs.get("name") == "csrf":
            self.value = attrs["value"]


def run():
    base = os.environ.get("TEST_BASE_URL", "http://127.0.0.1:58080")
    if not base.startswith("http://127.0.0.1:"):
        raise ValueError("This test requires a local, disposable deployment")
    inbox = Path(os.environ["TEST_SMTP_INBOX"])
    user = os.environ["TEST_ADMIN_USERNAME"]
    password = os.environ["TEST_ADMIN_PASSWORD"]
    cookies = CookieJar()
    browser = build_opener(NoRedirect(), HTTPCookieProcessor(cookies))

    def request(path, expected, values=None, origin=base):
        headers = {"Origin": origin} if values is not None else {}
        req = Request(base + path, None if values is None else urlencode(values).encode(), headers)
        try:
            response = browser.open(req, timeout=15)
        except HTTPError as error:
            response = error
        with response:
            body = response.read().decode(errors="replace")
            assert response.code == expected, (path, expected, response.code)
            assert not any(mark in body for mark in ("SQLSTATE[", "Fatal error:", "DEBUG VÝPIS", "Stack trace:")), path
            return body, response.headers

    for path in ("/", "/index.php?lang=en", "/index.php?lang=bg", "/galerie.php", "/sitemap.php", "/robots.txt", "/img/logo.svg"):
        request(path, 200)
    for path in ("/install_db.php", "/db.php", "/PHPMailer/get_oauth_token.php", "/migration/postgresql.sql"):
        request(path, 404)
    assert request("/admin/", 302)[1]["Location"] == "/admin/login.php"
    request("/admin/manage_reservation.php", 403, {"id": "1", "action": "delete"})
    request("/admin/login.php", 403, {"username": user, "password": password}, origin="https://different.example.test")
    request("/admin/login.php", 200, {"username": user, "password": "wrong"})
    request("/process_reservation.php", 303, {"dateRange": "2099-02-30"})
    request("/verify.php?token[]=x", 400)

    contact = f"terra-{uuid4().hex}@example.test"
    start = date.today() + timedelta(days=45)
    end = start + timedelta(days=2)
    form = {"name": "Zkušební Část", "phone": "+420000000000", "email": contact,
            "dateRange": f"{start} to {end}"}
    existing = {message.name for message in inbox.glob("*.eml")}
    reserve = request("/process_reservation.php", 303, form)[1]
    assert reserve["Location"].startswith("/index.php?success=verify")
    messages = [email.message_from_bytes(message.read_bytes(), policy=policy.default)
                for message in inbox.glob("*.eml") if message.name not in existing]
    assert len(messages) == 1 and contact in messages[0]["To"]
    link = re.search(r"/verify\.php\?token=[a-f0-9]{32}", messages[0].get_body(preferencelist=("plain",)).get_content())
    assert link
    request(link.group(), 303)
    request(link.group(), 404)
    assert str(start) in request("/availability.php", 200)[0]
    assert "unavailable" in request("/process_reservation.php", 303, form)[1]["Location"]

    cookie = request("/admin/login.php", 303, {"username": user, "password": password})[1]["Set-Cookie"]
    assert "HttpOnly" in cookie and "SameSite=Strict" in cookie
    page = request("/admin/index.php", 200)[0]
    assert "Zkušební Část" in page
    parser = CsrfField()
    parser.feed(page)
    match = re.search(r'name="id" value="([0-9]+)"', page)
    assert parser.value and match
    data = {"id": match[1], "action": "approve", "csrf": parser.value}
    request("/admin/manage_reservation.php", 403, {**data, "csrf": "wrong"})
    request("/admin/manage_reservation.php", 303, data)
    assert "Schváleno" in request("/admin/index.php", 200)[0]
    request("/admin/manage_reservation.php", 303, {**data, "action": "delete"})
    assert str(start) not in request("/availability.php", 200)[0]
    request("/admin/logout.php", 303, {"csrf": parser.value})
    request("/admin/", 302)
    assert len([message for message in inbox.glob("*.eml") if message.name not in existing]) == 3
    print("PASS: public routes, private routes, validation, SMTP capture, booking and verification, availability, admin auth, CSRF, approval, deletion and logout")


if __name__ == "__main__":
    run()
