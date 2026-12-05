#!/bin/sh
# Đóng gói bài nộp:  ./scripts/package.sh <MSSV1>_<HoTen1>_<MSSV2>_<HoTen2>
# Kết quả: ../<tên>/{source/, readme.txt}  và  ../<tên>.zip  (đặt Rubrik.docx + demo.mp4 vào ../<tên>/ rồi nén lại nếu cần)
set -e

NAME="${1:-}"
if [ -z "$NAME" ]; then
    echo "Cách dùng: $0 <MSSV1>_<HoTen1>_<MSSV2>_<HoTen2>   (ví dụ 52100001_NguyenVanA_52100002_TranThiB)" >&2
    exit 1
fi

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT_DIR="$(dirname "$ROOT")/$NAME"

rm -rf "$OUT_DIR" "$OUT_DIR.zip"
mkdir -p "$OUT_DIR/source"

# 1) Chép mã nguồn, bỏ những thứ không cần nộp (clean project)
tar -C "$ROOT" \
    --exclude='./.git' --exclude='./.github' --exclude='./.idea' --exclude='./.vscode' \
    --exclude='./vendor' --exclude='./node_modules' \
    --exclude='./.env' --exclude='./.env.*.local' \
    --exclude='./public/build' --exclude='./public/hot' --exclude='./public/storage' \
    --exclude='./database/*.sqlite' --exclude='./database/*.sqlite-journal' \
    --exclude='./storage/logs/*' --exclude='./storage/framework/cache/data/*' \
    --exclude='./storage/framework/sessions/*' --exclude='./storage/framework/views/*' \
    --exclude='./storage/app/public/*' --exclude='./storage/pail' \
    --exclude='./bootstrap/cache/*.php' \
    --exclude='./README.md' --exclude='./LARAVEL.md' --exclude='./PHAN_CONG.md' --exclude='./readme.txt' \
    --exclude='./scripts' --exclude='*.log' --exclude='.DS_Store' --exclude='Thumbs.db' \
    -cf - . | tar -C "$OUT_DIR/source" -xf -

# Giữ lại thư mục rỗng mà Laravel cần
for d in storage/logs storage/framework/cache/data storage/framework/sessions storage/framework/views storage/app/public bootstrap/cache; do
    mkdir -p "$OUT_DIR/source/$d"
    touch "$OUT_DIR/source/$d/.gitignore"
done

# 2) readme.txt nằm cùng cấp với thư mục source (đúng yêu cầu đề);
cp "$ROOT/readme.txt" "$OUT_DIR/readme.txt"

# 3) Nén ZIP cùng tên thư mục
(cd "$(dirname "$OUT_DIR")" && zip -qr "$NAME.zip" "$NAME")

echo "Đã tạo: $OUT_DIR.zip ($(du -h "$OUT_DIR.zip" | cut -f1))"
echo
echo "CÒN PHẢI LÀM TAY trước khi nộp:"
echo "  1. Điền MSSV/họ tên, URL online vào readme.txt"
echo "  2. Chép Rubrik.docx (giảng viên cung cấp) và demo.mp4 (>=1080p, đủ 28 mục) vào $OUT_DIR/"
echo "  3. Nén lại:  (cd \"$(dirname "$OUT_DIR")\" && rm -f $NAME.zip && zip -qr $NAME.zip $NAME)"
echo "  4. Nộp trên hệ thống e-learning (không nộp qua email)"
