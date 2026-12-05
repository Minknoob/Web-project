// User preferences (TV1): đổi sáng/tối bằng nút trên thanh trên (lưu vào DB)
// và xem trước ngay trên trang Cài đặt.
import '../core/bootstrap';

$(function () {
    const root = document.documentElement;

    function paintTheme(theme) {
        const isLight = theme === 'light';
        root.setAttribute('data-bs-theme', theme);

        $('#themeToggle')
            .attr('aria-label', isLight ? 'Change to dark theme' : 'Change to light theme')
            .find('.moon-icon').toggleClass('d-none', !isLight).end()
            .find('.sun-icon').toggleClass('d-none', isLight);

        $('meta[name="theme-color"]').attr('content', isLight ? '#f5f6f2' : '#080a0e');
    }

    // Nút đổi giao diện ở thanh trên cùng
    $('#themeToggle').on('click', function () {
        const previous = root.getAttribute('data-bs-theme') === 'light' ? 'light' : 'dark';
        const next = previous === 'light' ? 'dark' : 'light';

        paintTheme(next);

        window.axios.put('/preferences', { theme: next }).catch(() => {
            paintTheme(previous); // lưu thất bại thì trả lại giao diện cũ
        });
    });

    paintTheme(root.getAttribute('data-bs-theme') === 'light' ? 'light' : 'dark');

    // Trang Cài đặt: xem trước tức thì trước khi bấm Lưu
    const $form = $('#prefsForm');
    if ($form.length) {
        $form.on('change', 'input[name="theme"]', function () { paintTheme(this.value); });
        $form.on('change', 'input[name="font_size"]', function () {
            root.setAttribute('data-note-font', this.value);
        });
        $form.on('change', 'input[name="note_color"]', function () {
            root.setAttribute('data-note-color', this.value);
        });
    }
});
