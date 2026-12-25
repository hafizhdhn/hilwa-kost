<script>
document.querySelectorAll('[data-lihat-sandi]').forEach(function (b) {
    b.addEventListener('click', function () {
        var i = document.getElementById(b.dataset.lihatSandi), lihat = i.type === 'password';
        i.type = lihat ? 'text' : 'password';
        b.setAttribute('aria-pressed', lihat ? 'true' : 'false');
        b.setAttribute('aria-label', lihat ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
    });
});
(function () {
    var a = document.getElementById('password'), u = document.getElementById('password_confirmation'), t = document.getElementById('password_confirmation-bantuan');
    function cocok() { t.textContent = u.value ? (u.value === a.value ? 'Kata sandi cocok' : 'Kata sandi belum sama') : 'Ketik ulang kata sandi yang sama'; }
    a.addEventListener('input', cocok); u.addEventListener('input', cocok);
})();
</script>
