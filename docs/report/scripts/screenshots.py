# Chụp màn hình các trang của QLKho2 bằng Edge/Chrome headless qua DevTools Protocol (chỉ dùng thư viện chuẩn).
# Usage: python screenshots.py <base_url> <out_dir> [browser.exe]
# Yêu cầu server đang chạy (php artisan serve --port=8002) và dữ liệu mẫu đã seed.
import base64
import json
import os
import shutil
import socket
import struct
import subprocess
import sys
import tempfile
import time
import urllib.request

BASE, OUT = sys.argv[1].rstrip("/"), sys.argv[2]
BROWSER = sys.argv[3] if len(sys.argv) > 3 else r"C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe"
PORT = 9333
os.makedirs(OUT, exist_ok=True)


class DevTools:
    """WebSocket client tối giản cho 1 target của DevTools."""

    def __init__(self, ws_url):
        host_port, path = ws_url[len("ws://"):].split("/", 1)
        host, port = host_port.split(":")
        self.sock = socket.create_connection((host, int(port)))
        key = base64.b64encode(os.urandom(16)).decode()
        self.sock.sendall((f"GET /{path} HTTP/1.1\r\nHost: {host_port}\r\nUpgrade: websocket\r\nConnection: Upgrade\r\n"
                           f"Sec-WebSocket-Key: {key}\r\nSec-WebSocket-Version: 13\r\n\r\n").encode())
        resp = b""
        while b"\r\n\r\n" not in resp:
            resp += self.sock.recv(1)
        self.next_id = 0

    def _recv_exact(self, n):
        buf = b""
        while len(buf) < n:
            chunk = self.sock.recv(n - len(buf))
            if not chunk:
                raise ConnectionError("devtools closed")
            buf += chunk
        return buf

    def _recv(self):
        data = b""
        while True:
            b1, b2 = self._recv_exact(2)
            n = b2 & 0x7F
            if n == 126:
                n = struct.unpack(">H", self._recv_exact(2))[0]
            elif n == 127:
                n = struct.unpack(">Q", self._recv_exact(8))[0]
            data += self._recv_exact(n)
            if b1 & 0x80:
                return json.loads(data)

    def call(self, method, **params):
        self.next_id += 1
        payload = json.dumps({"id": self.next_id, "method": method, "params": params}).encode()
        mask = os.urandom(4)
        header = bytes([0x81])
        n = len(payload)
        if n < 126:
            header += bytes([0x80 | n])
        elif n < 65536:
            header += bytes([0x80 | 126]) + struct.pack(">H", n)
        else:
            header += bytes([0x80 | 127]) + struct.pack(">Q", n)
        self.sock.sendall(header + mask + bytes(b ^ mask[i % 4] for i, b in enumerate(payload)))
        while True:
            msg = self._recv()
            if msg.get("id") == self.next_id:
                if "error" in msg:
                    raise RuntimeError(f"{method}: {msg['error']}")
                return msg.get("result", {})

    def eval(self, js):
        return self.call("Runtime.evaluate", expression=js, returnByValue=True, awaitPromise=True)["result"].get("value")

    def goto(self, path):
        self.call("Page.navigate", url=BASE + path)
        for _ in range(100):
            time.sleep(0.15)
            if self.eval("document.readyState") == "complete":
                break
        time.sleep(0.4)

    def shot(self, path, name, full=True, clip_selector=None, prep=None):
        self.goto(path)
        if prep:
            self.eval(prep)
        params = {"format": "png", "captureBeyondViewport": full}
        if clip_selector:
            r = self.eval(f"(() => {{ const r = document.querySelector('{clip_selector}').getBoundingClientRect();"
                          f" return [r.x, r.y + window.scrollY, r.width, r.height]; }})()")
            params["clip"] = {"x": 0, "y": max(r[1] - 16, 0), "width": 1280, "height": r[3] + 32, "scale": 1}
        else:
            # cắt ảnh tới hết nội dung (khung .container cuối trang) để không thừa khoảng trắng phía dưới
            h = self.eval("Math.ceil([...document.querySelectorAll('body > .container')].pop().getBoundingClientRect().bottom"
                          " + window.scrollY + 32)")
            params["clip"] = {"x": 0, "y": 0, "width": 1280, "height": max(min(h, 2200), 320), "scale": 1}
        data = self.call("Page.captureScreenshot", **params)["data"]
        with open(os.path.join(OUT, name), "wb") as f:
            f.write(base64.b64decode(data))
        print("saved", name)

    def wait_path(self, cond):
        """Chờ trang sau khi submit form tải xong (tránh lệch CSRF token giữa 2 lần đăng nhập)."""
        for _ in range(100):
            time.sleep(0.15)
            try:
                path = self.eval("document.readyState === 'complete' ? location.pathname : ''")
            except ConnectionError:
                raise
            except Exception:
                continue
            if path and cond(path):
                return path
        raise TimeoutError("page did not load")

    def login(self, email):
        self.goto("/login")
        self.eval(f"document.querySelector('input[name=email]').value = '{email}';"
                  "document.querySelector('input[name=password]').value = 'password';"
                  "document.querySelector('form').submit()")
        self.wait_path(lambda p: p != "/login")

    def logout(self):
        self.eval("document.querySelector('form[action$=\"/logout\"]').submit()")
        self.wait_path(lambda p: p == "/login")


profile = tempfile.mkdtemp(prefix="qlkho2-shot-")
proc = subprocess.Popen([BROWSER, "--headless=new", f"--remote-debugging-port={PORT}", f"--user-data-dir={profile}",
                         "--window-size=1280,800", "--hide-scrollbars", "--no-first-run", "about:blank"])
try:
    for _ in range(50):
        try:
            targets = json.load(urllib.request.urlopen(f"http://127.0.0.1:{PORT}/json"))
            page = next(t for t in targets if t["type"] == "page")
            break
        except Exception:
            time.sleep(0.2)
    dt = DevTools(page["webSocketDebuggerUrl"])
    dt.call("Page.enable")
    dt.call("Emulation.setDeviceMetricsOverride", width=1280, height=800, deviceScaleFactor=1.5, mobile=False)

    dt.shot("/login", "ui_dang_nhap.png", full=False)

    dt.login("admin@qlkho.test")
    dt.shot("/", "ui_tong_quan.png")
    dt.shot("/products", "ui_san_pham.png")
    dt.shot("/stocks?low=1", "ui_ton_kho.png")
    dt.shot("/reports/import-export", "ui_bao_cao_nxt.png")
    draft = dt.eval("fetch('/exports?status=draft').then(r => r.text()).then(t => (t.match(/\\/exports\\/(\\d+)\"/) || [])[1])")
    dt.logout()

    dt.login("staff@qlkho.test")
    # điền thử 2 dòng (không lưu) để ảnh thấy được dropdown sản phẩm kèm tồn và giá bán
    dt.shot("/exports/create", "ui_form_phieu_xuat.png", prep=(
        "const s = n => document.querySelector(`[name=\"${n}\"]`);"
        "s('FK_Customer').selectedIndex = 1; s('Note').value = 'Xuất theo đơn hàng online';"
        "s('details[0][FK_Product]').selectedIndex = 1; s('details[0][Quantity]').value = 2;"
        "s('details[1][FK_Product]').selectedIndex = 30; s('details[1][Quantity]').value = 5;"
        "s('details[1][Price]').value = 820000;"))
    if draft:
        dt.shot(f"/exports/{draft}", "ui_phieu_staff.png")
    dt.shot("/reports", "ui_403.png", full=False)
    dt.logout()

    dt.login("manager@qlkho.test")
    if draft:
        dt.shot(f"/exports/{draft}", "ui_phieu_manager.png")
    dt.logout()
finally:
    proc.terminate()
    proc.wait(timeout=10)
    shutil.rmtree(profile, ignore_errors=True)
