// Tela de login: relógio, claro/escuro e "mostrar senha"
(() => {
    const raiz = document.documentElement;
    document.getElementById('tema').addEventListener('click', () => {
        raiz.dataset.tema = raiz.dataset.tema === 'escuro' ? 'claro' : 'escuro';
        try { localStorage.setItem('tema', raiz.dataset.tema); } catch (e) {}
    });
    document.querySelectorAll('.olho').forEach(b => b.addEventListener('click', () => {
        const campo = b.previousElementSibling, ver = campo.type === 'password';
        campo.type = ver ? 'text' : 'password';
        b.setAttribute('aria-pressed', ver);
    }));

    const dois = n => String(n).padStart(2, '0');
    function relogio() {
        const d = new Date();
        document.getElementById('hora').textContent = `${dois(d.getHours())}:${dois(d.getMinutes())}:${dois(d.getSeconds())}`;
        document.getElementById('data').textContent = d.toLocaleDateString('pt-BR', { weekday: 'long', day: 'numeric', month: 'long' });
    }
    relogio();
    setInterval(relogio, 1000);
})();
