"""Verify the SMV migration redirects on a deployed or local HTTP server."""

import argparse
import csv
from http.client import HTTPConnection, HTTPSConnection
from pathlib import Path
from urllib.parse import urljoin, urlsplit


MAP = Path(__file__).resolve().parents[2] / "docs/data/redirects.csv"
TRACKING_QUERY = "?utm_source=legacy-smoke&utm_campaign=release%20check"
FILLED_TARGETS = {"/vacatures/hcs_account-manager"}


def request(base, method, path):
    origin = urlsplit(base)
    connection_type = HTTPSConnection if origin.scheme == "https" else HTTPConnection
    connection = connection_type(origin.hostname, origin.port, timeout=15)
    try:
        connection.request(method, path)
        response = connection.getresponse()
        return response.status, response.getheader("Location")
    finally:
        connection.close()


def check(base, method, source, status, target=None):
    actual_status, location = request(base, method, source)
    actual_target = urljoin(base, location) if location else None
    expected_target = urljoin(base, target) if target else None
    if (actual_status, actual_target) != (status, expected_target):
        raise AssertionError(
            f"{method} {source}: expected {status} {expected_target}, "
            f"got {actual_status} {actual_target}"
        )


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("origin", help="Canonical origin, e.g. https://vacatures.marketing")
    parser.add_argument("--alias", help="HTTPS host alias to check against the canonical origin")
    args = parser.parse_args()
    base = args.origin.rstrip("/")
    origin = urlsplit(base)
    if (
        not origin.hostname
        or origin.scheme not in {"http", "https"}
        or base != f"{origin.scheme}://{origin.netloc}"
        or origin.username is not None
    ):
        parser.error("Use an HTTP(S) origin without a path, query, credentials or fragment")

    checks = 0
    with MAP.open(encoding="utf-8", newline="") as file:
        for row in csv.DictReader(file):
            source, target = row["legacy_url"], row["new_url"]
            if row["action"] == "KEEP":
                check(base, "GET", source, 200)
                checks += 1
                continue
            if row["action"] != "301":
                continue
            variants = {source}
            if source.rstrip("/") != target:
                variants.add(source.rstrip("/"))
            for variant in sorted(variants):
                for method in ("GET", "HEAD"):
                    check(base, method, variant, 301, target)
                    check(base, method, variant + TRACKING_QUERY, 301, target + TRACKING_QUERY)
                    checks += 2
            check(base, "HEAD", target, 404 if target in FILLED_TARGETS else 200)
            checks += 1
    for source in ("/jobs-2/unmapped", "/vacature/marketing-specialist-stage"):
        check(base, "GET", source, 404)
        checks += 1
    if args.alias:
        for source, target in (
            ("/", "/"),
            ("/vacatures", "/vacatures"),
            ("/vacatures/", "/vacatures"),
            ("/sitemap.xml", "/sitemap.xml"),
            ("/jobs-2/", "/vacatures"),
            ("/doorgroeien-in-sales-7-tips-voor-de-volgende-stap/", "/blog/doorgroeien-in-sales-7-tips"),
        ):
            check(args.alias, "HEAD", source + TRACKING_QUERY, 301, base + target + TRACKING_QUERY)
            checks += 1
    print(f"{checks} legacy redirect checks passed on {base}")


if __name__ == "__main__":
    main()
