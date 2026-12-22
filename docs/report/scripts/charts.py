# Vẽ sơ đồ thiết kế + biểu đồ số liệu cho báo cáo QLKho2 (MVC, một kho).
# Usage: python charts.py <data.json> <junit.xml> <out_dir>
import json
import os
import sys
import xml.etree.ElementTree as ET

import matplotlib

matplotlib.use("Agg")
import matplotlib.pyplot as plt
from matplotlib.patches import Ellipse, FancyArrowPatch, FancyBboxPatch, Rectangle

plt.rcParams["font.family"] = "Arial"
plt.rcParams["font.size"] = 10
plt.rcParams["axes.spines.top"] = False
plt.rcParams["axes.spines.right"] = False

DATA, JUNIT, OUT = sys.argv[1], sys.argv[2], sys.argv[3]
os.makedirs(OUT, exist_ok=True)
data = json.load(open(DATA, encoding="utf-8"))

BLUE, LBLUE = "#2F5597", "#DCE6F2"
GREEN, LGREEN = "#2E7D32", "#E3F1E4"
ORANGE, LORANGE = "#C55A11", "#FBE5D6"
GRAY, LGRAY = "#595959", "#F2F2F2"
PURPLE, LPURPLE = "#6A3D9A", "#ECE3F5"
RED = "#C00000"


def save(fig, name):
    path = os.path.join(OUT, name)
    fig.savefig(path, dpi=200, bbox_inches="tight", facecolor="white")
    plt.close(fig)
    print("saved", name)


def canvas(w, h, xmax=100, ymax=100):
    fig, ax = plt.subplots(figsize=(w, h))
    ax.set_xlim(0, xmax)
    ax.set_ylim(0, ymax)
    ax.axis("off")
    return fig, ax


def box(ax, x, y, w, h, text, fc=LBLUE, ec=BLUE, fs=9, bold=False, round_=True, lw=1.2):
    style = "round,pad=0.3,rounding_size=1.2" if round_ else "square,pad=0"
    ax.add_patch(FancyBboxPatch((x, y), w, h, boxstyle=style, fc=fc, ec=ec, lw=lw))
    ax.text(x + w / 2, y + h / 2, text, ha="center", va="center", fontsize=fs,
            fontweight="bold" if bold else "normal", wrap=True)


def arrow(ax, p1, p2, color=GRAY, style="-|>", ls="-", lw=1.1, text=None, fs=8, tpos=0.5, toff=(0, 1.2), rad=0.0):
    ax.add_patch(FancyArrowPatch(p1, p2, arrowstyle=style, mutation_scale=11, color=color, lw=lw,
                                 linestyle=ls, connectionstyle=f"arc3,rad={rad}"))
    if text:
        x = p1[0] + (p2[0] - p1[0]) * tpos + toff[0]
        y = p1[1] + (p2[1] - p1[1]) * tpos + toff[1]
        ax.text(x, y, text, ha="center", va="bottom", fontsize=fs, color="#222",
                bbox=dict(fc="white", ec="none", pad=0.6))


def dot(ax, x, y, r, **kw):
    """Hình tròn đúng tỉ lệ dù trục x, y có đơn vị khác nhau."""
    w, h = ax.figure.get_size_inches()
    (x0, x1), (y0, y1) = ax.get_xlim(), ax.get_ylim()
    ratio = ((y1 - y0) / h) / ((x1 - x0) / w)
    ax.add_patch(Ellipse((x, y), 2 * r, 2 * r * ratio, **kw))


def actor(ax, x, y, name, color=BLUE):
    dot(ax, x, y + 6.2, 1.4, fc="white", ec=color, lw=1.4)
    ax.plot([x, x], [y + 4.8, y + 1.6], color=color, lw=1.4)
    ax.plot([x - 2.2, x + 2.2], [y + 3.9, y + 3.9], color=color, lw=1.4)
    ax.plot([x, x - 1.8], [y + 1.6, y - 1.2], color=color, lw=1.4)
    ax.plot([x, x + 1.8], [y + 1.6, y - 1.2], color=color, lw=1.4)
    ax.text(x, y - 2.6, name, ha="center", va="top", fontsize=9, fontweight="bold")


# ---------------------------------------------------------------- 1. Use case
def use_case():
    fig, ax = canvas(11, 8.2, xmax=101)
    ax.set_ylim(-3, 100)
    ax.add_patch(Rectangle((22, 3), 56, 93, fc="#FAFBFD", ec=BLUE, lw=1.4))
    ax.text(50, 93.5, "Hệ thống quản lý kho hàng (QLKho2)", ha="center", fontsize=11, fontweight="bold", color=BLUE)

    cases = {
        "reg": (50, 87, "Đăng ký tài khoản"),
        "login": (50, 80, "Đăng nhập / Đăng xuất"),
        "pwd": (50, 73, "Đổi mật khẩu"),
        "dash": (50, 66, "Xem trang tổng quan"),
        "stock": (50, 59, "Xem tồn kho, thẻ kho"),
        "list": (50, 52, "Tra cứu sản phẩm, danh mục, đối tác"),
        "draft": (50, 45, "Lập / sửa / xóa phiếu nháp\n(nhập, xuất)"),
        "approve": (50, 36, "Duyệt / Hủy phiếu"),
        "master": (50, 29, "Quản lý danh mục\n(SP, danh mục, NCC, KH)"),
        "report": (50, 20.5, "Xem báo cáo,\ntải CSV / In PDF"),
        "users": (50, 11.5, "Quản lý người dùng\nvà phân quyền"),
    }
    for key, (x, y, t) in cases.items():
        ax.add_patch(Ellipse((x, y), 30, 6.2, fc=LBLUE if key not in ("approve", "master", "report", "users") else
                     (LORANGE if key != "users" else LPURPLE), ec=BLUE, lw=1.1))
        ax.text(x, y, t, ha="center", va="center", fontsize=8.6)

    # Khách bên trái; 3 tác nhân nội bộ bên phải, xếp theo thứ bậc kế thừa quyền
    actor(ax, 8, 80, "Khách", GRAY)
    actor(ax, 91, 59, "Nhân viên kho", BLUE)
    actor(ax, 91, 29, "Quản lý kho", ORANGE)
    actor(ax, 91, 4, "Quản trị viên", PURPLE)

    def link(a, key, side):
        x, y, _ = cases[key]
        ex = x - 15 if side == "L" else x + 15
        ax.plot([a[0], ex], [a[1], y], color="#7F7F7F", lw=0.9)

    for k in ("reg", "login"):
        link((11, 84), k, "L")
    for k in ("login", "pwd", "dash", "stock", "list", "draft"):
        link((88, 63), k, "R")
    for k in ("approve", "master", "report"):
        link((88, 33), k, "R")
    link((88, 8), "users", "R")

    # tổng quát hóa (kế thừa): mũi tên tam giác rỗng chỉ về tác nhân cha
    for (y1, y2) in ((38.5, 52.5), (13.5, 22.8)):
        ax.annotate("", xy=(97, y2), xytext=(97, y1),
                    arrowprops=dict(arrowstyle="-|>", color="#404040", lw=1.1, fc="white", mutation_scale=14))
    ax.text(98.6, 45.5, "kế thừa", fontsize=7.5, rotation=90, va="center", color="#404040")
    ax.text(98.6, 18, "kế thừa", fontsize=7.5, rotation=90, va="center", color="#404040")
    save(fig, "uc_tong_quan.png")


# ---------------------------------------------------------------- 2. Sequence
def sequence():
    fig, ax = canvas(12, 9.6)
    parts = ["Quản lý kho\n(trình duyệt)", "Form POST\n(Blade, @csrf)", "Middleware\nweb, auth, role", "ExportReceipt\nController",
             "StockService", "MySQL"]
    xs = [7, 23, 40, 57, 74, 92]
    top, bottom = 93, 3
    for x, p in zip(xs, parts):
        box(ax, x - 7, top - 3, 14, 7, p, fs=8.3, bold=True)
        ax.plot([x, x], [top - 3.4, bottom], color="#9E9E9E", lw=0.9, ls="--")

    msgs = [
        (0, 1, 86, "1. Bấm Duyệt phiếu + confirm()"),
        (1, 2, 81, "2. POST /exports/{id}/approve\ncookie session + _token CSRF"),
        (2, 2, 76, "3. Kiểm tra CSRF, session, role\nadmin / manager (sai → trang 403)"),
        (2, 3, 70, "4. approve(request, export)"),
        (3, 4, 65, "5. approveExport(receipt, user)"),
        (4, 5, 60, "6. BEGIN TRANSACTION; SELECT phiếu\nFOR UPDATE (phải đang draft)"),
    ]
    for a, b, y, t in msgs:
        if a == b:
            ax.add_patch(FancyArrowPatch((xs[a], y + 1.2), (xs[a], y - 1.8), arrowstyle="-|>", mutation_scale=10,
                                         connectionstyle="arc3,rad=-1.4", color=BLUE, lw=1))
            ax.text(xs[a] + 3, y - 0.3, t, fontsize=7.8, va="center")
        else:
            arrow(ax, (xs[a], y), (xs[b], y), color=BLUE, text=t, fs=7.8, toff=(0, 0.4))

    # khung loop
    ax.add_patch(Rectangle((60, 36.5), 38, 18, fc="none", ec=GRAY, lw=1))
    ax.add_patch(Rectangle((60, 51.3), 13, 3.2, fc=LGRAY, ec=GRAY, lw=1))
    ax.text(66.5, 52.9, "loop mỗi dòng", fontsize=7.5, ha="center", va="center", fontweight="bold")
    arrow(ax, (xs[4], 48), (xs[5], 48), color=BLUE, text="7. SELECT Products ... FOR UPDATE", fs=7.8, toff=(0, 0.4))
    arrow(ax, (xs[5], 44.5), (xs[4], 44.5), color=GRAY, ls="--", text="Quantity hiện tại", fs=7.8, toff=(0, 0.4))
    arrow(ax, (xs[4], 40), (xs[5], 40), color=BLUE, text="8. UPDATE Products; INSERT StockMovements", fs=7.8,
          toff=(0, 0.4))

    # alt frame
    ax.add_patch(Rectangle((1, 3.5), 97, 31, fc="none", ec=RED, lw=1.1))
    ax.add_patch(Rectangle((1, 31.3), 6, 3.2, fc="#FDECEA", ec=RED, lw=1))
    ax.text(4, 32.9, "alt", fontsize=8, ha="center", va="center", fontweight="bold", color=RED)
    ax.text(9, 32.9, "[đủ tồn cho mọi dòng]", fontsize=7.8, va="center", color=RED)
    arrow(ax, (xs[4], 29.5), (xs[5], 29.5), color=BLUE, text="9. Status = approved; COMMIT", fs=7.8, toff=(0, 0.4))
    arrow(ax, (xs[3], 25.5), (xs[1], 25.5), color=GREEN, ls="--",
          text="10. 302 redirect /exports/{id} ->with('success', 'Duyệt phiếu xuất thành công')", fs=7.8, toff=(0, 0.4))
    ax.plot([1, 98], [20, 20], color=RED, lw=0.9, ls="--")
    ax.text(9, 18.2, "[không đủ tồn]", fontsize=7.8, color=RED)
    arrow(ax, (xs[4], 15), (xs[5], 15), color=RED, ls="--", text="ROLLBACK", fs=7.8, toff=(0, 0.4))
    arrow(ax, (xs[4], 12.5), (xs[2], 12.5), color=RED, ls="--",
          text="throw BusinessException (Handler bắt lỗi)", fs=7.8, toff=(0, 0.4))
    arrow(ax, (xs[2], 8.5), (xs[1], 8.5), color=RED, ls="--",
          text="11. 302 back()->with('error', '... không đủ tồn (còn a, cần b)')", fs=7.8, toff=(6, 0.4))
    arrow(ax, (xs[1], 6), (xs[0], 6), color=GRAY, ls="--", text="trang phiếu hiện thông báo", fs=7.8, toff=(0, 0.4))
    save(fig, "seq_duyet_phieu_xuat.png")


# ---------------------------------------------------------------- 3. State
def state():
    fig, ax = canvas(10, 4.6, ymax=92)
    dot(ax, 6, 50, 1.6, color="black")
    box(ax, 26, 40, 20, 20, "Chờ duyệt\n(draft)", fc=LORANGE, ec=ORANGE, fs=10, bold=True)
    box(ax, 70, 66, 22, 18, "Đã duyệt\n(approved)", fc=LGREEN, ec=GREEN, fs=10, bold=True)
    box(ax, 70, 16, 22, 18, "Đã hủy\n(cancelled)", fc=LGRAY, ec=GRAY, fs=10, bold=True)
    for cx, cy in ((98, 75), (98, 25), (36, 6)):
        dot(ax, cx, cy, 1.5, fc="white", ec="black", lw=1.4)
        dot(ax, cx, cy, 0.85, color="black")

    arrow(ax, (8.3, 50), (25.5, 50), text="Tạo phiếu\n(mọi role)", fs=8)
    arrow(ax, (46.5, 55), (69.5, 73), text="Duyệt [manager, admin]\ncộng / trừ tồn + ghi thẻ kho", fs=8, toff=(-6, 1))
    arrow(ax, (46.5, 45), (69.5, 27), text="Hủy [manager, admin]\ntồn kho không đổi", fs=8, toff=(-6, -9))
    arrow(ax, (36, 39.5), (36, 8.3), text="Xóa phiếu nháp", fs=8, toff=(7, -2))
    ax.add_patch(FancyArrowPatch((30, 60.5), (42, 60.5), arrowstyle="-|>", mutation_scale=10,
                                 connectionstyle="arc3,rad=-1.6", color=GRAY, lw=1))
    ax.text(36, 83, "Sửa (người tạo, manager, admin)", ha="center", fontsize=8)
    arrow(ax, (92.5, 75), (95.9, 75))
    arrow(ax, (92.5, 25), (95.9, 25))
    ax.text(81, 89, "Không sửa / hủy được nữa", ha="center", fontsize=7.8, color=GREEN, style="italic")
    save(fig, "state_phieu.png")


# ---------------------------------------------------------------- 4. Architecture
def architecture():
    fig, ax = canvas(11, 7.8)

    def layer(y, h, title, color, fc):
        ax.add_patch(FancyBboxPatch((2, y), 96, h, boxstyle="round,pad=0.2,rounding_size=1", fc=fc, ec=color, lw=1.3))
        ax.text(4, y + h - 2.6, title, fontsize=9.5, fontweight="bold", color=color)

    layer(77, 21, "TRÌNH DUYỆT – nhận HTML đã render sẵn (resources/views)", BLUE, "#F4F7FC")
    for i, t in enumerate(["Blade + Bootstrap 5\nlayouts/master,\nnavbar theo vai trò", "Form HTML\n@csrf, @method PUT / DELETE\nlọc bằng form GET",
                           "Mỗi module 1 thư mục\nindex · create · edit · show", "window.print() · confirm()\nIn / lưu PDF, tải CSV"]):
        box(ax, 4 + i * 23.8, 79.5, 21.5, 11.5, t, fs=8.2)

    arrow(ax, (50, 76.5), (50, 70.5), color=BLUE, style="<|-|>", lw=1.5)
    ax.text(52, 72.8, "HTTP GET / POST form  ·  cookie laravel_session  ·  trả về view hoặc redirect", fontsize=8.5, color=BLUE)

    layer(4, 66, "SERVER – Laravel 9 (PHP 8.0), mô hình MVC", ORANGE, "#FFF9F4")
    box(ax, 4, 58, 44, 7, "routes/web.php (67 route, Route::resource)  ·  api.php để trống", fc="white", ec=ORANGE, fs=8.4)
    box(ax, 52, 58, 44, 7, "Middleware: web (session, CSRF) → auth → role:admin,manager", fc="white", ec=ORANGE, fs=8.4)
    box(ax, 4, 41, 92, 13, "", fc="white", ec=ORANGE)
    ax.text(6, 51.5, "Controllers (app/Http/Controllers) – return view(...) / redirect()->with('success')", fontsize=8.6, fontweight="bold")
    ctrls = ["Auth", "User", "Category", "Product", "Supplier", "Customer",
             "Stock", "ImportReceipt", "ExportReceipt", "Dashboard", "Report"]
    for i, c in enumerate(ctrls):
        r, k = divmod(i, 6)
        ax.text(11 + k * 15, 47.3 - r * 3.8, c, fontsize=8, ha="center",
                bbox=dict(fc=LORANGE, ec=ORANGE, lw=0.6, boxstyle="round,pad=0.25"))
    box(ax, 4, 26, 44, 11, "StockService\nlưu phiếu, duyệt/hủy, changeStock()\nDB::transaction + lockForUpdate", fc=LORANGE, ec=ORANGE, fs=8.4)
    box(ax, 52, 26, 44, 11, "Exceptions\\Handler + BusinessException\nlỗi nghiệp vụ / khóa ngoại → back()->with('error')\nsai quyền → abort(403) → errors/403", fc=LORANGE, ec=ORANGE, fs=8.4)
    box(ax, 4, 8, 92, 13, "Eloquent Models (11)  ·  Role, User, Category, Supplier, Customer, Product (Quantity = tồn),\n"
                          "ImportReceipt(+Detail), ExportReceipt(+Detail), StockMovement",
        fc="white", ec=ORANGE, fs=8.4)
    for x in (26, 74):
        arrow(ax, (x, 57.5), (x, 54.5), color=ORANGE)
    arrow(ax, (26, 40.5), (26, 37.5), color=ORANGE)
    arrow(ax, (74, 40.5), (74, 37.5), color=RED, ls="--")
    ax.text(75.5, 38.3, "exception", fontsize=7.5, color=RED)
    arrow(ax, (26, 25.5), (26, 21.5), color=ORANGE)
    arrow(ax, (50, 40.5), (50, 21.5), color=ORANGE)

    ax.add_patch(FancyBboxPatch((80, -6.5), 18, 9, boxstyle="round,pad=0.2,rounding_size=1", fc=LGREEN, ec=GREEN, lw=1.3))
    ax.text(89, -2, "MySQL / MariaDB\n(XAMPP) – DB qlkho2", ha="center", va="center", fontsize=8.4, fontweight="bold")
    arrow(ax, (89, 7.5), (89, 2.8), color=GREEN, style="<|-|>", lw=1.4)
    ax.set_ylim(-8, 100)
    save(fig, "kien_truc.png")


# ---------------------------------------------------------------- 5. ERD
def table(ax, x, y, name, cols, w=19, color=BLUE, fc=LBLUE):
    """Vẽ bảng với góc trên-trái (x, y). Trả về dict tọa độ cạnh để nối quan hệ."""
    rh = 2.6
    h = rh * (len(cols) + 1)
    ax.add_patch(Rectangle((x, y - rh), w, rh, fc=color, ec=color))
    ax.text(x + w / 2, y - rh / 2, name, ha="center", va="center", color="white", fontsize=8.4, fontweight="bold")
    ax.add_patch(Rectangle((x, y - h), w, h - rh, fc="white", ec=color, lw=1))
    for i, c in enumerate(cols):
        key = ""
        if c.startswith("PK "):
            key, c = "PK", c[3:]
        elif c.startswith("FK "):
            key, c = "FK", c[3:]
        cy = y - rh * (i + 1.5)
        ax.text(x + 0.8, cy, key, fontsize=6.5, va="center", color=RED if key == "PK" else ORANGE, fontweight="bold")
        ax.text(x + 4, cy, c, fontsize=7.2, va="center")
    return {"l": (x, y - h / 2), "r": (x + w, y - h / 2), "t": (x + w / 2, y), "b": (x + w / 2, y - h)}


def rel(ax, a, b, label="1 – n", rad=0.0, tpos=0.5):
    ax.add_patch(FancyArrowPatch(a, b, arrowstyle="-", color="#7F7F7F", lw=1, connectionstyle=f"arc3,rad={rad}"))
    ax.plot(*b, marker="o", ms=3.5, color="#7F7F7F")
    mx, my = a[0] + (b[0] - a[0]) * tpos, a[1] + (b[1] - a[1]) * tpos
    ax.text(mx, my, label, fontsize=6.8, ha="center", va="center", color="#404040",
            bbox=dict(fc="white", ec="none", pad=0.4))


def erd_master():
    fig, ax = canvas(11, 7.6)
    roles = table(ax, 2, 96, "Roles", ["PK Id", "Code (unique)", "Name"])
    users = table(ax, 2, 76, "users", ["PK id", "FK FK_Role", "name, email (unique)", "Phone, IsActive", "password, remember_token"], w=22)
    cat = table(ax, 34, 96, "Categories", ["PK Id", "Name (unique)", "Description"], w=22)
    prod = table(ax, 34, 76, "Products", ["PK Id", "Code (unique)", "Name, Unit", "ImportPrice, SalePrice",
                                          "Quantity (tồn hiện tại)", "MinStock", "FK FK_Category"], w=22, color=GREEN, fc=LGREEN)
    mv = table(ax, 30, 44, "StockMovements (thẻ kho)", ["PK Id", "FK FK_Product", "Type (import / export)", "RefType, RefId, RefCode",
                                                        "Quantity (+/-)", "BalanceAfter", "MovementDate"], w=30, color=GREEN)
    sup = table(ax, 74, 96, "Suppliers", ["PK Id", "Code (unique)", "Name, Phone", "Email, Address"], w=20, color=GRAY)
    cus = table(ax, 74, 72, "Customers", ["PK Id", "Code (unique)", "Name, Phone", "Email, Address"], w=20, color=GRAY)

    rel(ax, roles["b"], users["t"])
    rel(ax, cat["b"], prod["t"])
    rel(ax, prod["b"], (mv["t"][0] + 3, mv["t"][1]), "1 – n\nmỗi lần duyệt phiếu")
    ax.text(74, 44, "Tồn kho = Products.Quantity (một kho duy nhất).\nTổng StockMovements.Quantity của mỗi sản phẩm\n"
                    "luôn bằng Products.Quantity.\n\nSuppliers / Customers và users được\ntham chiếu từ phiếu nhập / xuất\n(xem hình tiếp theo).",
            fontsize=7.6, color=GRAY, va="top")
    ax.set_ylim(22, 98)
    save(fig, "erd_danh_muc_ton_kho.png")


def erd_receipts():
    fig, ax = canvas(11, 7.4)
    common = ["FK FK_CreatedBy → users", "FK FK_ApprovedBy → users", "Status (draft/approved/cancelled)"]
    imp = table(ax, 6, 96, "ImportReceipts", ["PK Id", "Code (PN00001, unique)",
                                              "FK FK_Supplier → Suppliers", *common, "ReceiptDate, ApprovedAt", "TotalAmount, Note"], w=38)
    impd = table(ax, 6, 64, "ImportReceiptDetails", ["PK Id", "FK FK_ImportReceipt", "FK FK_Product → Products",
                                                     "Quantity, Price", "Amount"], w=38)
    exp = table(ax, 56, 96, "ExportReceipts", ["PK Id", "Code (PX00001, unique)",
                                               "FK FK_Customer → Customers", *common, "ReceiptDate, ApprovedAt", "TotalAmount, Note"], w=38)
    expd = table(ax, 56, 64, "ExportReceiptDetails", ["PK Id", "FK FK_ExportReceipt", "FK FK_Product → Products",
                                                      "Quantity, Price", "Amount"], w=38)
    for h, d in ((imp, impd), (exp, expd)):
        rel(ax, h["b"], d["t"], "1 – n\ncascade")
    ax.text(50, 44, "FK → bảng đích được ghi ngay trong cột.  Khóa ngoại tới danh mục (sản phẩm, đối tác, người dùng) dùng RESTRICT:\n"
                    "không xóa được dữ liệu đã phát sinh phiếu.  Chi tiết → phiếu dùng CASCADE: xóa phiếu nháp xóa luôn các dòng.",
            ha="center", va="top", fontsize=7.6, color=GRAY)
    ax.set_ylim(37, 98)
    save(fig, "erd_phieu.png")


# ---------------------------------------------------------------- Data charts
def millions(v):
    return v / 1e6


def chart_monthly():
    rows = [m for m in data["dash"]["Monthly"] if m["ImportValue"] or m["ExportValue"]]
    labels = [m["Month"] for m in rows]
    imp = [millions(m["ImportValue"]) for m in rows]
    exp = [millions(m["ExportValue"]) for m in rows]
    fig, ax = plt.subplots(figsize=(9.5, 4.2))
    x = range(len(labels))
    ax.bar([i - 0.2 for i in x], imp, 0.4, color=BLUE, label="Giá trị nhập")
    ax.bar([i + 0.2 for i in x], exp, 0.4, color="#20A386", label="Giá trị xuất")
    ax.set_xticks(list(x), labels)
    ax.set_ylabel("Triệu đồng (thang log)")
    ax.set_yscale("log")
    ax.set_ylim(1000, max(imp) * 2.5)
    ax.yaxis.set_major_formatter(matplotlib.ticker.FuncFormatter(lambda v, _: f"{v:,.0f}".replace(",", ".")))
    ax.grid(axis="y", alpha=0.3)
    ax.legend(frameon=False, ncol=2, loc="upper right")
    for i in x:
        for off, v in ((-0.2, imp[i]), (0.2, exp[i])):
            if v:
                ax.text(i + off, v * 1.08, f"{v / 1000:,.1f}".replace(".", ","), ha="center", fontsize=7.5)
    ax.text(0.01, 0.97, "Nhãn trên cột: tỷ đồng.  Tháng đầu gồm phiếu nhập tồn đầu kỳ.",
            transform=ax.transAxes, fontsize=8, color=GRAY, va="top")
    save(fig, "chart_nhap_xuat_thang.png")


def chart_category():
    rows = data["dash"]["StockByCategory"]
    rows = sorted(rows, key=lambda r: -float(r["Value"]))
    fig, ax = plt.subplots(figsize=(6.4, 4.4))
    colors = [BLUE, "#20A386", "#F2B705", "#ED7D31", PURPLE, RED, GRAY]
    total = sum(float(r["Value"]) for r in rows)
    wedges, _ = ax.pie([float(r["Value"]) for r in rows], colors=colors[: len(rows)], startangle=90,
                       wedgeprops=dict(width=0.38, edgecolor="white"))
    ax.text(0, 0, f"{total / 1e9:,.1f} tỷ đ".replace(".", ","), ha="center", va="center", fontsize=13, fontweight="bold")
    ax.legend(wedges, [f"{r['Name']} – {float(r['Value']) / total * 100:.1f}%".replace(".", ",") for r in rows],
              loc="center left", bbox_to_anchor=(1, 0.5), frameon=False)
    save(fig, "chart_ton_theo_loai.png")



def chart_top():
    rows = data["dash"]["TopExport"][::-1]
    fig, ax = plt.subplots(figsize=(8.5, 3.2))
    names = [f"{r['Code']} – {r['Name']}" for r in rows]
    qty = [int(float(r["Quantity"])) for r in rows]
    ax.barh(names, qty, color="#20A386")
    for i, r in enumerate(rows):
        ax.text(qty[i] + 0.3, i, f"{qty[i]} SP · {float(r['Amount']) / 1e6:,.0f} tr đ".replace(",", "."), va="center", fontsize=8.5)
    ax.set_xlabel("Số lượng xuất (30 ngày gần nhất)")
    ax.set_xlim(0, max(qty) * 1.45)
    save(fig, "chart_top_xuat.png")


def chart_status():
    st = data["status"]
    kinds = list(st.keys())
    labels = {"approved": ("Đã duyệt", GREEN), "draft": ("Chờ duyệt", "#F2B705"), "cancelled": ("Đã hủy", GRAY)}
    fig, ax = plt.subplots(figsize=(8.5, 2.8))
    left = [0] * len(kinds)
    for key, (lab, color) in labels.items():
        vals = [int(st[k].get(key, 0)) for k in kinds]
        ax.barh(kinds, vals, left=left, color=color, label=lab)
        left = [a + b for a, b in zip(left, vals)]
    # ghi tổng hợp bên phải mỗi thanh để số nhỏ không đè lên nhau
    for i, k in enumerate(kinds):
        s = st[k]
        ax.text(left[i] + 2, i, f"duyệt {s.get('approved', 0)} · chờ {s.get('draft', 0)} · hủy {s.get('cancelled', 0)}",
                va="center", fontsize=8.5)
    ax.set_xlim(0, max(left) * 1.35)
    ax.legend(frameon=False, ncol=3, loc="upper center", bbox_to_anchor=(0.5, 1.25))
    ax.set_xlabel("Số phiếu")
    ax.invert_yaxis()
    save(fig, "chart_trang_thai_phieu.png")


def chart_tests():
    root = ET.parse(JUNIT).getroot()
    cases = [c for c in root.iter("testcase") if "WebFlowTest" in (c.get("class") or c.get("classname") or "")]
    vi = {
        "test_guest_is_redirected_to_login_and_can_log_in": "Khách bị chuyển /login, đăng nhập được (*)",
        "test_locked_account_cannot_log_in": "Tài khoản bị khóa không đăng nhập được",
        "test_role_middleware_limits_pages": "Middleware role: 403 đúng theo vai trò",
        "test_import_then_export_changes_stock": "Nhập → duyệt cộng tồn; xuất vượt tồn bị chặn",
        "test_staff_cannot_edit_other_users_draft": "Nhân viên không sửa / xóa phiếu người khác",
        "test_category_with_products_cannot_be_deleted": "Không xóa danh mục còn sản phẩm",
        "test_all_pages_render": "37 trang render được (admin)",
        "test_report_csv_download": "Báo cáo tải CSV đúng định dạng",
    }
    names = [vi.get(c.get("name"), c.get("name")) for c in cases][::-1]
    times = [float(c.get("time")) * 1000 for c in cases][::-1]
    failed = [any(ch.tag in ("failure", "error") for ch in c) for c in cases][::-1]
    fig, ax = plt.subplots(figsize=(8.5, 3.4))
    ax.barh(names, times, color=[RED if f else GREEN for f in failed])
    ax.set_xscale("log")
    for i, t in enumerate(times):
        ax.text(t * 1.12, i, f"{t:,.0f} ms – đạt".replace(",", ".") if not failed[i] else "LỖI", va="center", fontsize=8)
    ax.set_xlabel("Thời gian chạy (ms, thang log)")
    ax.set_xlim(min(times) * 0.7, max(times) * 4)
    ax.set_title(f"{len(cases) - sum(failed)}/{len(cases)} ca kiểm thử tính năng đạt (PHPUnit)", fontsize=11, loc="left")
    ax.text(0, -0.32, "(*) ca đầu tiên gồm cả thời gian migrate cơ sở dữ liệu kiểm thử (RefreshDatabase)",
            transform=ax.transAxes, fontsize=7.5, color=GRAY)
    save(fig, "chart_ket_qua_test.png")


for fn in (use_case, sequence, state, architecture, erd_master, erd_receipts,
           chart_monthly, chart_category, chart_top, chart_status, chart_tests):
    fn()
