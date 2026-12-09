// Menu do topo: ao clicar em uma aba, a anterior encolhe e a nova aumenta na hora
(() => {
    const abas = document.querySelectorAll('body > aside nav a');
    const atual = document.querySelector('body > aside nav a.ativo');
    const marcar = aba => abas.forEach(a => a.classList.toggle('ativo', a === aba));
    abas.forEach(a => a.addEventListener('click', ev => {
        if (!ev.ctrlKey && !ev.metaKey && !ev.shiftKey) marcar(a);
    }));
    // ao voltar pelo navegador, a página reaparece com a aba certa marcada
    window.addEventListener('pageshow', () => marcar(atual));
})();

// Menu do perfil, ao lado do título
(() => {
    const botao = document.getElementById('perfil');
    const menu = document.getElementById('menu-perfil');
    if (!botao || !menu) return;
    const abrir = sim => { menu.hidden = !sim; botao.setAttribute('aria-expanded', sim); };
    botao.addEventListener('click', () => abrir(menu.hidden));
    document.addEventListener('click', ev => { if (!ev.target.closest('.perfil')) abrir(false); });
    document.addEventListener('keydown', ev => { if (ev.key === 'Escape') abrir(false); });
})();

// Funcionários e fornecedores em uma caixa com busca (lado a lado não escala com muita gente)
(() => {
    const caixa = (titulo, antes, classe) => {
        const rotulo = document.createElement('label');
        rotulo.className = 'caixa-equipe ' + classe;
        const select = document.createElement('select');
        rotulo.append(titulo, select);
        antes.before(rotulo);
        antes.classList.add('virou-caixa');
        return select;
    };
    // nova venda: quem está vendendo
    const escolhas = document.querySelector('#pdv .escolhas');
    if (escolhas) {
        const radios = [...escolhas.querySelectorAll('input[type=radio]')];
        const select = caixa('Funcionário', escolhas, '');
        select.add(new Option('Selecione o funcionário...', ''));
        radios.forEach(r => select.add(new Option(r.parentElement.querySelector('span').lastChild.textContent.trim(), r.value, r.checked, r.checked)));
        select.addEventListener('change', () => radios.forEach(r => r.checked = r.value === select.value));
    }
    // filtros por funcionário (vendas) e por fornecedor (produtos)
    document.querySelectorAll('main .equipe').forEach(equipe => {
        const links = [...equipe.querySelectorAll('a')];
        const produtos = new URLSearchParams(location.search).get('p') === 'produtos';
        const select = caixa(produtos ? 'Filtrar por fornecedor' : 'Filtrar por funcionário', equipe, 'naoimprime');
        links.forEach(a => {
            const ativo = a.classList.contains('ativo');
            select.add(new Option(a.lastChild.textContent.trim(), a.href, ativo, ativo));
        });
        select.addEventListener('change', () => location.href = select.value);
    });
})();
