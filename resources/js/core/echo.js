import './bootstrap';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Pusher = Pusher;

let echo = null;

/**
 * Tạo kết nối WebSocket tới Reverb (một lần duy nhất).
 * Không hardcode host: mặc định dùng đúng host của trang đang mở,
 * key (và cổng, nếu Reverb chạy cổng riêng) lấy từ biến VITE_REVERB_* lúc build.
 */
export function getEcho() {
    if (echo) {
        return echo;
    }

    const key = import.meta.env.VITE_REVERB_APP_KEY;
    if (!key) {
        return null; // chưa cấu hình realtime thì bỏ qua, ứng dụng vẫn chạy bình thường
    }

    const secure = window.location.protocol === 'https:';
    // Có VITE_REVERB_PORT (chạy local, Reverb ở cổng riêng) thì dùng nó; nếu không thì dùng chính
    // cổng của trang web (Docker / reverse proxy chuyển tiếp đường dẫn /app tới Reverb).
    const port = Number(
        import.meta.env.VITE_REVERB_PORT || window.location.port || (secure ? 443 : 80)
    );

    echo = new Echo({
        broadcaster: 'reverb',
        key,
        wsHost: import.meta.env.VITE_REVERB_HOST || window.location.hostname,
        wsPort: port,
        wssPort: port,
        forceTLS: secure,
        enabledTransports: ['ws', 'wss'],
    });

    return echo;
}
