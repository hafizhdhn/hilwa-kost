<script>
(function () {
    var i = document.getElementById('password'), t = document.getElementById('kekuatan-teks'), b = document.querySelectorAll('[data-batang]');
    var label = ['Sangat lemah', 'Lemah', 'Cukup', 'Kuat', 'Sangat kuat'], warna = ['#C9302C', '#C9302C', '#8F4508', '#1F5E33', '#1F5E33'];
    i.addEventListener('input', function () {
        var v = i.value, s = 0;
        if (v.length >= 10) s++;
        if (/[a-z]/.test(v) && /[A-Z]/.test(v)) s++;
        if (/\d/.test(v)) s++;
        if (/[^A-Za-z0-9]/.test(v) || v.length >= 14) s++;
        b.forEach(function (el, n) { el.style.background = v && n < s ? warna[s] : ''; });
        t.textContent = 'Kekuatan kata sandi: ' + (v ? label[s] : '-');
    });
})();
</script>
