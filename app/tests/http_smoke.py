"""Run from the host after make migrate: python app/tests/http_smoke.py."""
import http.cookiejar
import json
import os
import urllib.error
import urllib.request
import uuid

BASE = os.environ.get("TEST_BASE_URL", "http://127.0.0.1:8080")
class Client:
    def __init__(self):
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        self.csrf = None

    def request(self, method, path, status, body=None, token=True):
        headers = {"Accept": "application/json"}
        data = None
        if body is not None:
            data = json.dumps(body).encode()
            headers["Content-Type"] = "application/json"
        if token and self.csrf:
            headers["X-CSRF-Token"] = self.csrf
        request = urllib.request.Request(BASE + path, data=data, headers=headers, method=method)
        try:
            response = self.opener.open(request, timeout=15)
        except urllib.error.HTTPError as error:
            response = error
        with response:
            result = json.loads(response.read() or b"null")
            assert response.status == status, (method, path, response.status, status, result)
        return result

    def register(self):
        self.csrf = self.request("GET", "/api/auth/csrf", 200)["data"]["csrf_token"]
        self.email = f"smoke-{uuid.uuid4().hex}@example.test"
        self.password = uuid.uuid4().hex
        result = self.request("POST", "/api/auth/register", 201, {"email": self.email, "password": self.password})["data"]
        self.csrf = result["csrf_token"]
        assert self.request("GET", "/api/auth/me", 200)["data"]["user"]["email"] == self.email

a, b = Client(), Client()
a.request("GET", "/health.php", 200)
a.request("GET", "/api/boards", 401)
a.register()
b.register()
a.request("POST", "/api/boards", 419, {"name": "Invalid CSRF"}, token=False)
a.request("POST", "/api/boards", 422, {"name": ""})
board = a.request("POST", "/api/boards", 201, {"name": "Smoke board"})["data"]["board"]["id"]
try:
    b.request("GET", f"/api/boards/{board}", 404)
    b.request("DELETE", f"/api/boards/{board}", 404)
    col1 = a.request("POST", f"/api/boards/{board}/columns", 201, {"name": "Todo"})["data"]["column"]["id"]
    col2 = a.request("POST", f"/api/boards/{board}/columns", 201, {"name": "Done"})["data"]["column"]["id"]
    card = a.request("POST", f"/api/columns/{col1}/cards", 201, {"title": "Task"})["data"]["card"]["id"]
    a.request("PATCH", f"/api/cards/{card}", 200, {"column_id": col2, "title": "Done task"})
    assert a.request("GET", f"/api/cards/{card}", 200)["data"]["card"]["column_id"] == col2
    b.request("GET", f"/api/cards/{card}", 404)
    b.request("PATCH", f"/api/cards/{card}", 404, {"title": "Not yours"})
finally:
    a.request("DELETE", f"/api/boards/{board}", 204)
a.request("GET", f"/api/cards/{card}", 404)
a.request("POST", "/api/auth/logout", 204)
a.request("GET", "/api/auth/me", 401)
a.csrf = a.request("GET", "/api/auth/csrf", 200)["data"]["csrf_token"]
a.request("POST", "/api/auth/login", 200, {"email": a.email, "password": a.password})
assert a.request("GET", "/api/auth/me", 200)["data"]["user"]["email"] == a.email
print("PASS: registration, session, CSRF, validation, board/column/card CRUD, ownership, logout/login")
