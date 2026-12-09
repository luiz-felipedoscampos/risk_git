// Busca rápida e avisos do cabeçalho
(() => {
    const campo = document.getElementById('pesquisa');
    if (!campo) return;
    const caixa = document.getElementById('resultados');
    const sino = document.getElementById('sino');
    const lista = document.getElementById('lista-avisos');
    const indice = JSON.parse(campo.dataset.indice);
    const limpar = t => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    let marcado = 0;

    function marcar(i) {
        const links = caixa.querySelectorAll('a');
        if (!links.length) return;
        marcado = (i + links.length) % links.length;
        links.forEach((a, n) => a.classList.toggle('marcado', n === marcado));
        links[marcado].scrollIntoView({ block: 'nearest' });
    }
    function pesquisar() {
        const q = limpar(campo.value.trim());
        caixa.textContent = '';
        caixa.hidden = !q;
        if (!q) return;
        const achados = indice.filter(i => limpar(i[0]).includes(q)).slice(0, 8);
        for (const [nome, tipo, destino] of achados) {
            const a = document.createElement('a');
            a.href = destino;
            a.append(Object.assign(document.createElement('span'), { textContent: nome }),
                Object.assign(document.createElement('small'), { textContent: tipo }));
            caixa.append(a);
        }
        if (!achados.length) caixa.append(Object.assign(document.createElement('p'), { textContent: 'Nada encontrado.' }));
        marcar(0);
    }
    function avisos(abrir) {
        lista.hidden = !abrir;
        sino.setAttribute('aria-expanded', abrir);
    }

    campo.addEventListener('input', pesquisar);
    campo.addEventListener('focus', () => { avisos(false); pesquisar(); });
    campo.addEventListener('keydown', ev => {
        if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') {
            ev.preventDefault();
            marcar(marcado + (ev.key === 'ArrowDown' ? 1 : -1));
        }
        if (ev.key === 'Enter') caixa.querySelector('a.marcado')?.click();
        if (ev.key === 'Escape') { caixa.hidden = true; campo.blur(); }
    });
    sino.addEventListener('click', () => { caixa.hidden = true; avisos(lista.hidden); });
    document.addEventListener('click', ev => {
        if (!ev.target.closest('.pesquisa')) caixa.hidden = true;
        if (!ev.target.closest('.avisos')) avisos(false);
    });
    document.addEventListener('keydown', ev => {
        if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 'k') { ev.preventDefault(); campo.focus(); campo.select(); }
        if (ev.key === 'Escape') avisos(false);
    });
})();
