# Hướng dẫn chạy NoteApp bằng Docker

## Yêu cầu

- [Docker](https://docs.docker.com/get-docker/) và Docker Compose (Docker Desktop trên Windows/macOS hoặc Docker Engine kèm plugin `docker compose` trên Linux).

## Chạy nhanh

Tại thư mục gốc của dự án (nơi chứa `docker-compose.yml`), chạy:

```bash
docker compose up --build
```

Hoặc chạy ở chế độ nền:

```bash
docker compose up -d --build
```

Sau khi các container khởi động xong:

- Truy cập ứng dụng tại: `http://localhost:8000`
- WebSocket (Laravel Reverb) được Apache proxy sẵn qua đường dẫn `/app` trên cùng cổng web.
- Ở lần chạy đầu tiên, hệ thống tự động tạo `APP_KEY`, chạy database migration, tạo `storage:link` và nạp sẵn tài khoản demo:
  - Email: `alice@example.com`, `bob@example.com`, `carol@example.com`
  - Mật khẩu: `Demo@1234`

## Dùng ứng dụng khi server tạm dừng (offline)

Tính năng offline hoạt động trên cùng trình duyệt, thiết bị và địa chỉ ứng dụng đã dùng khi online. Hãy đăng nhập, mở trang NoteApp khi server còn chạy và chờ service worker đăng ký/cache ứng dụng. Service worker chỉ hoạt động trên `localhost` hoặc HTTPS. Ghi chú không đặt mật khẩu và ảnh đính kèm được lưu trong IndexedDB của trình duyệt; ghi chú có mật khẩu không được lưu offline.

Để thử khi dừng server:

- **Local:** để trang NoteApp đang mở, dừng `php artisan serve` bằng `Ctrl+C`.
- **Docker:** từ thư mục dự án, chạy `docker compose stop`; chạy `docker compose start` để bật lại.

Ứng dụng kiểm tra kết nối tới server định kỳ. Khi mất kết nối, thanh thông báo sẽ chuyển sang offline và các ghi chú đã cache vẫn dùng được. Có thể tạo, sửa, ghim hoặc xóa ghi chú; thay đổi và ảnh mới được giữ trên thiết bị để tránh mất dữ liệu. Một số thao tác cần server, như chia sẻ hoặc quản lý tài khoản, không dùng được khi offline.

Khi server hoạt động lại, ứng dụng tự đồng bộ các thay đổi đang chờ; cũng có thể bấm **Sync notes**. Hãy dùng đúng trình duyệt và địa chỉ (bao gồm port) cũ để truy cập dữ liệu đã cache. Nếu cần tải lại trang khi server đang tắt, service worker có thể mở bản NoteApp đã cache; lần truy cập đầu tiên phải thực hiện khi online.

`docker compose stop`, `docker compose start` và `docker compose down` không xóa dữ liệu trong volume. Tránh `docker compose down -v` khi chỉ muốn thử offline: lệnh đó xóa database và ảnh trên server.

## Tùy chỉnh cấu hình

Bạn có thể truyền trực tiếp biến môi trường hoặc khai báo trong file `.env` đặt cạnh `docker-compose.yml`:

| Biến | Mặc định | Mô tả |
|---|---|---|
| `NOTEAPP_PORT` | `8000` | Cổng HTTP trên máy host |
| `NOTEAPP_URL` | `http://localhost:8000` | URL công khai của ứng dụng |
| `SEED_DEMO` | `true` | Nạp dữ liệu demo ở lần chạy đầu (`false` để tắt) |

Ví dụ đổi sang cổng `9000`:

- **PowerShell:**
  ```powershell
  $env:NOTEAPP_PORT=9000; $env:NOTEAPP_URL="http://localhost:9000"; docker compose up --build
  ```
- **Bash:**
  ```bash
  NOTEAPP_PORT=9000 NOTEAPP_URL=http://localhost:9000 docker compose up --build
  ```

## Cấu hình gửi email (SMTP)

Docker cấu hình gửi mail trực tiếp qua SMTP (không fallback sang log). Để sử dụng tính năng xác minh email và đặt lại mật khẩu, hãy khai báo các biến sau trong file `.env` cạnh `docker-compose.yml`:

```env
MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=your-email@gmail.com
MAIL_PASSWORD=your-app-password
```

- Với Gmail, hãy sử dụng **App Password**.
- Mặc định `MAIL_FROM_ADDRESS` sẽ lấy theo `MAIL_USERNAME`. Nếu nhà cung cấp SMTP yêu cầu một địa chỉ alias khác đã xác minh, hãy cập nhật `MAIL_FROM_ADDRESS` trong phần `environment` của service `app` ở [docker-compose.yml](docker-compose.yml).

## Chạy với HTTPS (Caddy + Let's Encrypt)

Khi triển khai lên máy chủ có tên miền đã trỏ về IP và mở cổng `80`, `443`, dùng profile `https`:

```bash
DOMAIN=notes.example.com NOTEAPP_URL=https://notes.example.com docker compose --profile https up -d --build
```

## Các lệnh quản lý

- Xem log các service:
  ```bash
  docker compose logs -f
  ```
- Dừng ứng dụng (giữ nguyên dữ liệu SQLite và file tải lên trong volume):
  ```bash
  docker compose down
  ```
- Dừng ứng dụng và xóa toàn bộ dữ liệu trong volume (`app-data`, `app-storage`):
  ```bash
  docker compose down -v
  ```
