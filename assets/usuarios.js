// Busca e filtro dos colaboradores, sem recarregar a página
(() => {
    const busca = document.querySelector('#us-busca');
    if (!busca) return;
    const limpar = t => t.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    let filtro = '';
    const aplicar = () => {
        let n = 0;
        document.querySelectorAll('.us').forEach(c => {
            const ok = limpar(c.dataset.busca).includes(limpar(busca.value.trim())) && (filtro === '' || c.dataset.acesso === filtro);
            c.hidden = !ok;
            if (ok) n++;
        });
        document.querySelector('.us-vazio').hidden = n > 0;
    };
    busca.addEventListener('input', aplicar);
    document.querySelectorAll('[data-f]').forEach(b => b.addEventListener('click', () => {
        filtro = b.dataset.f;
        document.querySelectorAll('[data-f]').forEach(x => x.classList.toggle('ativo', x === b));
        aplicar();
    }));
})();
