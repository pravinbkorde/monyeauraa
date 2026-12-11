"""Exercise the shop against a freshly seeded, disposable MySQL database."""

import base64
import http.cookiejar
import json
import os
import re
import sys
import urllib.error
import urllib.parse
import urllib.request
import uuid


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


base = sys.argv[1].rstrip("/")
password = os.environ["STORE_ADMIN_PASSWORD"]
username = os.environ.get("STORE_TEST_ADMIN", "smoke")
client = urllib.request.build_opener(
    urllib.request.ProxyHandler({}),
    urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()),
    NoRedirect(),
)


def hit(path, status=200, data=None, files=None, location=None):
    headers = {}
    content = None
    if files:
        boundary = uuid.uuid4().hex
        headers["Content-Type"] = f"multipart/form-data; boundary={boundary}"
        parts = []
        for key, value in data.items():
            parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"\r\n\r\n{value}\r\n'.encode())
        for key, (name, mime, value) in files.items():
            parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"; filename="{name}"\r\n'
                         f'Content-Type: {mime}\r\n\r\n'.encode() + value + b"\r\n")
        content = b"".join(parts) + f"--{boundary}--\r\n".encode()
    elif data is not None:
        content = urllib.parse.urlencode(data).encode()
    request = urllib.request.Request(base + path, data=content, headers=headers)
    try:
        response = client.open(request, timeout=10)
    except urllib.error.HTTPError as error:
        response = error
    with response:
        body = response.read()
        assert response.code == status, (path, response.code, status, body[:250])
        assert b"Warning:" not in body and b"Fatal error:" not in body, (path, body[:250])
        if location:
            assert response.headers["Location"] == location, (path, response.headers["Location"], location)
        return body, response.headers


def body(path, *args, **kwargs):
    return hit(path, *args, **kwargs)[0].decode()


def token(path):
    return re.search(r'name="_token" value="([a-f0-9]{64})"', body(path))[1]


def mutate(path, data, location, files=None):
    return hit(path, 303, data | {"_token": csrf}, files, location)


assert body("/up") == "OK"
seeded_home = body("/")
assert "The Shape of Silence" in seeded_home
assert '<x-book-cover' not in seeded_home, "Storefront still contains an unrendered Blade cover"
assert seeded_home.count('<span class="cover"') == 7, "Expected a featured cover and six catalog covers"
hit("/assets/storefront.js")
hit("/moneyauraa-logo.png")
for resource in ("categories", "authors", "landing-page", "footer"):
    json.loads(body("/api/" + resource))
catalog = json.loads(body("/api/books?page_size=1&category_id=1"))
assert catalog["total"] == 2 and catalog["items"][0]["title"] == "The Shape of Silence"
assert "pdf_file" not in json.loads(body("/api/books/1"))
assert json.loads(body("/api/books?search=memory"))["total"] == 1
assert json.loads(body("/api/books?search=%25"))["total"] == 0
hit("/api/books?page_size=101", 422)
hit("/storage/pdfs/hidden.pdf", 404)
hit("/admin", 303, location="/admin/login")
hit("/api/admin/books/1/pdf", 303, location="/admin/login")
csrf = token("/admin/login")
hit("/admin/login", 419, {"username": username, "password": password})
mutate("/admin/login", {"username": username, "password": "incorrect"}, "/admin/login")
assert "Invalid username or password" in body("/admin/login")
mutate("/admin/login", {"username": username, "password": password}, "/admin")
csrf = token("/admin")
for section in ("books", "categories", "authors", "landing-page", "footer", "password", "notifications", "payments"):
    hit("/admin/" + section)

suffix = uuid.uuid4().hex[:8]
category = "Smoke Fiction " + suffix
mutate("/admin/categories", {"name": category, "display_order": 0, "active": 1}, "/admin/categories")
category_id = next(item["id"] for item in json.loads(body("/api/categories")) if item["name"] == category)
category_path = f"/admin/categories/{category_id}"
mutate(category_path, {"_method": "PUT", "name": category + " Updated", "display_order": 0, "active": 1},
       "/admin/categories")
assert category + " Updated" in body(category_path)
title = "Smoke Edition " + suffix
book_fields = {"title": title, "category_id": category_id, "price": "12.50", "display_order": 0}
cover = base64.b64decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRuoAAAAASUVORK5CYII=")
pdf = b"%PDF-1.7\n%%EOF\n"
mutate("/admin/books", book_fields | {"active": 1}, "/admin/books", {
    "cover_image": ("cover.png", "image/png", cover),
    "pdf": ("edition.pdf", "application/pdf", pdf),
})
book = json.loads(body("/api/books?search=" + urllib.parse.quote(title)))["items"][0]
assert book["price"] == 12.5 and "pdf_file" not in book
book_path = f"/admin/books/{book['id']}"
assert title in body("/admin/books?sort=price&direction=asc&search=" + suffix)
assert "Edit Book" in body(book_path + "?mode=edit")
assert hit(book["cover_url"])[0] == cover
cover_path = book["cover_url"].removeprefix("/api")
assert f'src="{cover_path}"' in body("/")
admin_cover_path = "/admin" + cover_path
assert hit(admin_cover_path)[0] == cover
content, headers = hit(book_path + "/pdf")
assert content == pdf and "attachment" in headers["Content-Disposition"] and "edition.pdf" in headers["Content-Disposition"]
assert "inline" in hit(book_path + "/pdf?preview=1")[1]["Content-Disposition"]

mutate(category_path, {"_method": "DELETE"}, category_path)
assert "This category is assigned to books" in body(category_path)
landing_fields = {"heading": "New heading", "book_title": "Edition", "button_text": "Browse",
                  "button_link": "#books", "active": 1}
mutate("/admin/landing-page", landing_fields, "/admin/landing-page",
       {"book_image": ("featured.png", "image/png", cover)})
landing = json.loads(body("/api/landing-page"))
landing_path = f"/admin/landing-page/{landing['id']}"
mutate(landing_path, landing_fields | {"_method": "PUT", "heading": "Updated heading"}, "/admin/landing-page")
assert "Updated heading" in body(landing_path)
assert hit(landing["image_url"])[0] == cover
assert f'src="{landing["image_url"].removeprefix("/api")}"' in body("/")
author_fields = {"name": "Featured Author", "display_order": 0, "active": 1}
mutate("/admin/authors", author_fields, "/admin/authors", {"photo": ("author.png", "image/png", cover)})
author = next(item for item in json.loads(body("/api/authors")) if item["name"] == "Featured Author")
author_path = f"/admin/authors/{author['id']}"
mutate(author_path, author_fields | {"_method": "PUT", "bio": "Updated author bio"}, "/admin/authors")
assert "Updated author bio" in body(author_path)
assert hit(author["image_url"])[0] == cover
assert f'src="{author["image_url"].removeprefix("/api")}"' in body("/")
mutate("/admin/footer", {"_method": "PUT", "heading": "New footer", "links[0][label]": "Browse",
                         "links[0][url]": "#books"}, "/admin/footer")
assert json.loads(body("/api/footer"))["links"] == [{"label": "Browse", "url": "#books"}]
purchase = {"book_id": book["id"], "display_name": "Verified Reader", "reference": suffix}
mutate("/admin/notifications", purchase, "/admin/notifications")
assert "Verified Reader" not in body("/")
mutate("/admin/notifications", purchase | {"confirmed": 1}, "/admin/notifications")
mutate("/admin/notifications", purchase | {"confirmed": 1}, "/admin/notifications")
assert "This purchase reference already exists" in body("/admin/notifications")
home = body("/")
assert all(phrase in home for phrase in ("Updated heading", "Featured Author", "New footer", "Verified Reader", title))
mutate(book_path, book_fields | {"_method": "PUT"}, "/admin/books")
hit(book["cover_url"], 404)
assert hit(admin_cover_path)[0] == cover
assert title not in body("/")
mutate(book_path, {"_method": "DELETE"}, "/admin/books")
hit(book_path + "/pdf", 404)
hit(admin_cover_path, 404)
mutate(category_path, {"_method": "DELETE"}, "/admin/categories")
hit(category_path, 404)
mutate(landing_path, {"_method": "DELETE"}, "/admin/landing-page")
hit(landing["image_url"], 404)
mutate(author_path, {"_method": "DELETE"}, "/admin/authors")
hit(author["image_url"], 404)

new_password = password + "2"
mutate("/admin/password", {"password": new_password}, "/admin/login")
hit("/admin", 303, location="/admin/login")
csrf = token("/admin/login")
mutate("/admin/login", {"username": username, "password": new_password}, "/admin")
csrf = token("/admin")
mutate("/admin/logout", {}, "/admin/login")
hit("/admin", 303, location="/admin/login")
print("Storefront, catalog, admin CRUD, uploads, private delivery, notices and password flows passed.")
