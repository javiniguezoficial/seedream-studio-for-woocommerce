#!/usr/bin/env python3
"""
HTTP-level integration tests: drive the plugin through REAL HTTP requests to the local WordPress
(REST API with an application password, and WP-Cron for Action Scheduler), so the code runs in the
same context as in production (no WP-CLI preloading of wp-admin/includes).

BytePlus responses are emulated by the test-only mu-plugin tests/docker/mu-plugins/sdst-http-mock.php.
Requires the dev stack from tests/docker/docker-compose.yml on http://localhost:8089.

    python3 -I tests/integration/run-http.py
"""
import base64
import json
import os
import subprocess
import sys
import time
import urllib.error
import urllib.request

BASE = "http://localhost:8089"
COMPOSE = os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "docker", "docker-compose.yml")
RESULTS = {"pass": 0, "fail": 0, "failures": []}


def wp(*args):
    out = subprocess.run(["docker", "compose", "-f", COMPOSE, "exec", "-T", "cli", "wp", *args], capture_output=True, text=True)
    if out.returncode != 0:
        raise RuntimeError(out.stderr.strip() or out.stdout.strip())
    return out.stdout.strip()


def check(cond, label):
    if cond:
        RESULTS["pass"] += 1
        print(f"  ✔ {label}")
    else:
        RESULTS["fail"] += 1
        RESULTS["failures"].append(label)
        print(f"  ✘ {label}")


class Client:
    def __init__(self, user, password):
        self.auth = "Basic " + base64.b64encode(f"{user}:{password}".encode()).decode()

    def call(self, method, route, data=None, auth=True):
        url = f"{BASE}/?rest_route=/seedream-studio/v1{route}"
        body = json.dumps(data).encode() if data is not None else None
        req = urllib.request.Request(url, data=body, method=method)
        req.add_header("Content-Type", "application/json")
        if auth:
            req.add_header("Authorization", self.auth)
        try:
            with urllib.request.urlopen(req, timeout=300) as res:
                return res.status, json.loads(res.read() or b"null")
        except urllib.error.HTTPError as err:
            raw = err.read()
            try:
                return err.code, json.loads(raw)
            except ValueError:
                return err.code, {"raw": raw.decode(errors="replace")[:500]}


def main():
    print("== Setup")
    wp("option", "update", "sdst_test_http_mock", "1")
    wp("option", "update", "sdst_test_http_calls", "0")
    wp("eval", "\\SeedreamStudio\\Plugin::instance()->credentials->save_key('local-placeholder-key-not-valid-0001');"
       "$s=get_option('seedream_studio_settings',array()); $s['daily_image_limit']=0; update_option('seedream_studio_settings',$s);")
    app_pass = wp("user", "application-password", "create", "admin", "sdst-http-tests", "--porcelain")
    client = Client("admin", app_pass)
    product = int(wp("eval", "echo wc_get_product_id_by_sku('MUG-AUR-01');"))
    ref = int(wp("eval", f"echo wc_get_product({product})->get_image_id();"))
    print(f"  product #{product}, reference #{ref}")

    try:
        print("== REST over HTTP")
        code, _ = client.call("GET", "/status", auth=False)
        check(code == 401, f"anonymous /status → {code}")

        code, data = client.call("POST", "/jobs", {"mode": "commercial", "product_id": product, "prompt": "Studio photo", "source_attachment_id": ref, "size": "1K", "count": 1})
        check(code == 201, f"create job → {code}")
        job_id = data["jobs"][0]["id"]
        code, job = client.call("POST", f"/jobs/{job_id}/run")
        check(code == 200 and job.get("status") == "completed", f"run job over HTTP → {job.get('status')} {job.get('error_message', '')[:120]}")
        check(job.get("saved_images") == 1 and len(job.get("results", [])) == 1, "image downloaded and saved in the media library (wp_tempnam available)")

        code, data = client.call("POST", "/jobs", {"mode": "layers", "product_id": product, "prompt": "", "source_attachment_id": ref, "max_images": 2})
        job_id = data["jobs"][0]["id"]
        code, job = client.call("POST", f"/jobs/{job_id}/run")
        check(job.get("status") == "completed" and len(job.get("results", [])) == 2, f"layer decomposition over HTTP → {job.get('status')}")

        print("== Download failure after generation (paid image must be recoverable)")
        wp("option", "update", "sdst_test_http_mock", "fail-downloads")
        code, data = client.call("POST", "/jobs", {"mode": "commercial", "product_id": product, "prompt": "Studio photo", "source_attachment_id": ref, "size": "1K"})
        job_id = data["jobs"][0]["id"]
        code, job = client.call("POST", f"/jobs/{job_id}/run")
        check(job.get("status") == "completed" and job.get("can_retry_download") and job.get("saved_images") == 0, "failed download keeps the job recoverable (not interrupted)")
        wp("option", "update", "sdst_test_http_mock", "1")
        calls_before = int(wp("option", "get", "sdst_test_http_calls"))
        code, job = client.call("POST", f"/jobs/{job_id}/retry-downloads")
        calls_after = int(wp("option", "get", "sdst_test_http_calls"))
        check(job.get("saved_images") == 1 and not job.get("can_retry_download"), "retry download saves the image")
        check(calls_after == calls_before, "retry download sends no new generation request")

        print("== Batch through WP-Cron + Action Scheduler (web context)")
        ids = [int(x) for x in wp("eval", "echo implode(',', wc_get_products(array('limit'=>2,'return'=>'ids','orderby'=>'ID','order'=>'ASC')));").split(",")]
        code, data = client.call("POST", "/batches", {"mode": "commercial", "product_ids": ids, "prompt": "Studio photo", "size": "1K"})
        check(code == 201, f"batch created → {code}")
        batch_id = data["batch"]["id"]
        status = ""
        deadline = time.time() + 240
        while time.time() < deadline:
            try:
                urllib.request.urlopen(f"{BASE}/wp-cron.php", timeout=120).read()
            except Exception:
                pass
            code, batch = client.call("GET", f"/batches/{batch_id}")
            status = batch.get("status")
            if status in ("completed", "paused", "cancelled"):
                break
            time.sleep(5)
        saved = sum(len(j.get("images", [])) for j in batch.get("jobs", []))
        errors = [j.get("error_message") for j in batch.get("jobs", []) if j.get("error_message")]
        check(status == "completed" and saved == len(ids), f"batch processed by WP-Cron → {status}, {saved} images {errors[:1]}")
    finally:
        print("== Cleanup")
        wp("option", "delete", "sdst_test_http_mock")
        wp("option", "delete", "sdst_test_http_calls")
        uuid = wp("user", "application-password", "list", "admin", "--name=sdst-http-tests", "--field=uuid")
        for u in uuid.splitlines():
            wp("user", "application-password", "delete", "admin", u)

    print(f"\nTOTAL: {RESULTS['pass']} passed, {RESULTS['fail']} failed")
    for f in RESULTS["failures"]:
        print("  FAIL", f)
    sys.exit(1 if RESULTS["fail"] else 0)


if __name__ == "__main__":
    main()
