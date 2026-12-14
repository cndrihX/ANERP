#!/usr/bin/env python3
"""Local RS256 licensing fixture for clean-install CI only.

This server is intentionally kept inside the GitHub Actions Compose network.
It issues a short test entitlement using a private key generated at job runtime.
It is not part of the OVA image and is not used by production bootstrap.
"""
from __future__ import annotations

import base64
import hashlib
import json
import os
import subprocess
import time
from datetime import datetime, timedelta, timezone
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from threading import Lock
from urllib.parse import urlparse

HOST = "0.0.0.0"
PORT = int(os.environ.get("ANERP_TEST_LICENSE_PORT", "8765"))
ISSUER = os.environ.get("ANERP_TEST_LICENSE_ISSUER", "http://license-mock:8765").rstrip("/")
PRIVATE_KEY = Path(os.environ["ANERP_TEST_LICENSE_PRIVATE_KEY_PATH"])
EXPECTED_KEY = os.environ.get(
    "ANERP_TEST_LICENSE_KEY",
    "ANERP-OVA-A1B2C3-A1B2C3-A1B2C3-A1B2C3-A1B2C3-A1B2C3-A1B2C3-A1B2C3",
)
LICENSE_ID = "d2e6d4f0-1c52-4a2b-9b76-6f16a0d7a001"
COMPANY_ID = "a4c1b9e2-53d7-4a36-8b2a-9e8f1d4c1001"
TERMS_VERSION = "2026-12-09"
DOCUMENTS = [
    {
        "code": "ova-eula",
        "title": "ANERP OVA End User Licence Agreement",
        "version": TERMS_VERSION,
        "body": "CI fixture only: evaluation of the ANERP company-wide subscription activation flow.",
    },
    {
        "code": "service-terms",
        "title": "ANERP Service Terms",
        "version": TERMS_VERSION,
        "body": "CI fixture only: no production service or customer rights are created.",
    },
    {
        "code": "privacy-policy",
        "title": "ANERP Privacy Policy",
        "version": TERMS_VERSION,
        "body": "CI fixture only: no customer personal data is processed.",
    },
]
LOCK = Lock()
ACTIVATIONS: dict[str, dict[str, str]] = {}


def b64url(data: bytes) -> str:
    return base64.urlsafe_b64encode(data).rstrip(b"=").decode("ascii")


def sign_entitlement(installation_id: str, fingerprint: str) -> str:
    now = int(time.time())
    license_expiry = datetime.now(timezone.utc) + timedelta(days=365)
    header = b64url(json.dumps({"alg": "RS256", "typ": "JWT", "kid": "anerp-license-v1"}, separators=(",", ":")).encode())
    claims = {
        "iss": ISSUER,
        "aud": "anerp-ova",
        "sub": LICENSE_ID,
        "companyId": COMPANY_ID,
        "companyName": "ANERP CI Test Company",
        "planCode": "ova_annual",
        "planName": "ANERP OVA Annual",
        "installationId": installation_id,
        "fingerprintDigest": hashlib.sha256(fingerprint.encode()).hexdigest(),
        "licenseExpiresAt": license_expiry.isoformat().replace("+00:00", "Z"),
        "iat": now,
        "exp": min(int(license_expiry.timestamp()), now + 72 * 60 * 60),
    }
    payload = b64url(json.dumps(claims, separators=(",", ":")).encode())
    signing_input = f"{header}.{payload}".encode("ascii")
    signed = subprocess.run(
        ["openssl", "dgst", "-sha256", "-sign", str(PRIVATE_KEY)],
        input=signing_input,
        check=True,
        stdout=subprocess.PIPE,
        stderr=subprocess.PIPE,
    ).stdout
    return f"{header}.{payload}.{b64url(signed)}"


class Handler(BaseHTTPRequestHandler):
    server_version = "ANERP-CI-License-Fixture/1.0"

    def log_message(self, fmt: str, *args: object) -> None:
        # Keep CI output clean. Errors are returned as JSON with an explicit code.
        return

    def send_json(self, status: int, value: dict[str, object]) -> None:
        body = json.dumps(value).encode("utf-8")
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Cache-Control", "no-store")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def read_json(self) -> dict[str, object] | None:
        try:
            size = int(self.headers.get("Content-Length", "0"))
            if size < 1 or size > 12_000:
                return None
            value = json.loads(self.rfile.read(size))
            return value if isinstance(value, dict) else None
        except (ValueError, json.JSONDecodeError):
            return None

    def do_GET(self) -> None:
        path = urlparse(self.path).path
        if path == "/health":
            return self.send_json(200, {"ok": True})
        if path == "/api/licensing/terms":
            return self.send_json(
                200,
                {
                    "termsVersion": TERMS_VERSION,
                    "required": [document["code"] for document in DOCUMENTS],
                    "documents": DOCUMENTS,
                },
            )
        return self.send_json(404, {"ok": False, "error": "Not found"})

    def do_POST(self) -> None:
        path = urlparse(self.path).path
        body = self.read_json()
        if body is None:
            return self.send_json(400, {"ok": False, "error": "Invalid JSON request"})

        if path == "/api/licensing/activate":
            key = str(body.get("licenseKey", ""))
            installation_id = str(body.get("installationId", ""))
            fingerprint = str(body.get("fingerprint", ""))
            accepted = set(str(item) for item in body.get("acceptedDocuments", []))
            required = {f'{doc["code"]}:{doc["version"]}' for doc in DOCUMENTS}
            if key != EXPECTED_KEY:
                return self.send_json(404, {"ok": False, "error": "CI test licence key not recognised"})
            if not installation_id or len(fingerprint) < 32:
                return self.send_json(400, {"ok": False, "error": "Installation identity is invalid"})
            if str(body.get("termsVersion", "")) != TERMS_VERSION or not required.issubset(accepted):
                return self.send_json(422, {"ok": False, "error": "Current test terms were not accepted"})
            secret = base64.urlsafe_b64encode(os.urandom(48)).rstrip(b"=").decode()
            with LOCK:
                ACTIVATIONS[installation_id] = {
                    "fingerprint": fingerprint,
                    "secret": secret,
                }
            token = sign_entitlement(installation_id, fingerprint)
            return self.send_json(200, {"ok": True, "entitlementToken": token, "activationSecret": secret})

        if path == "/api/licensing/validate":
            installation_id = str(body.get("installationId", ""))
            fingerprint = str(body.get("fingerprint", ""))
            with LOCK:
                activation = ACTIVATIONS.get(installation_id)
            if not activation:
                return self.send_json(404, {"ok": False, "error": "CI installation not found"})
            if activation["fingerprint"] != fingerprint or activation["secret"] != str(body.get("activationSecret", "")):
                return self.send_json(403, {"ok": False, "error": "CI installation identity mismatch"})
            if str(body.get("licenseId", "")) != LICENSE_ID:
                return self.send_json(404, {"ok": False, "error": "CI licence record not found"})
            token = sign_entitlement(installation_id, fingerprint)
            return self.send_json(200, {"ok": True, "entitlementToken": token})

        return self.send_json(404, {"ok": False, "error": "Not found"})


if not PRIVATE_KEY.is_file():
    raise SystemExit("CI test licensing private key was not mounted.")
ThreadingHTTPServer((HOST, PORT), Handler).serve_forever()
