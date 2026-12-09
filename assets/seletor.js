// Filtro próprio no lugar do <select>: busca, iniciais e teclado.
// O <select> original continua no formulário (envio e campo obrigatório iguais).
(() => {
    const limpar = t => t.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    const iniciais = t => t.split(/\s+/).filter(p => /^[\p{L}\p{N}]/u.test(p)).slice(0, 2).map(p => p[0]).join('').toUpperCase();
    const novo = (tag, classe, texto) => {
        const el = document.createElement(tag);
        if (classe) el.className = classe;
        if (texto !== undefined) el.textContent = texto;
        return el;
    };

    document.querySelectorAll('main select').forEach((select, n) => {
        const vazio = select.querySelector('option[value=""]')?.textContent || 'Selecione...';
        const opcoes = [...select.options].filter(o => o.value !== '');
        const nome = (select.closest('label')?.firstChild?.textContent || 'Opções').replace('*', '').trim();

        const caixa = novo('span', 'seletor');
        const botao = novo('button', 'seletor-botao');
        botao.type = 'button';
        botao.setAttribute('aria-haspopup', 'listbox');
        botao.setAttribute('aria-expanded', 'false');
        const selo = novo('i'), rotulo = novo('span'), seta = novo('em');
        botao.append(selo, rotulo, seta);

        const painel = novo('span', 'seletor-painel');
        painel.hidden = true;
        const busca = novo('input', 'seletor-busca');
        busca.type = 'text';
        busca.placeholder = 'Digite para filtrar';
        busca.autocomplete = 'off';
        busca.setAttribute('aria-label', 'Filtrar: ' + nome);
        const lista = novo('span', 'seletor-lista');
        lista.id = 'seletor-' + n;
        lista.setAttribute('role', 'listbox');
        botao.setAttribute('aria-controls', lista.id);
        const rodape = novo('span', 'seletor-rodape');
        const conta = novo('span');
        rodape.append(conta, novo('span', '', '↑↓ navegar · Enter escolher'));
        painel.append(busca, lista, rodape);
        const erro = novo('small', 'seletor-erro', 'Escolha uma opção.');
        erro.hidden = true;

        select.before(caixa);
        caixa.append(botao, select, painel, erro);
        select.classList.add('seletor-original');
        select.tabIndex = -1;
        select.setAttribute('aria-hidden', 'true');

        let visiveis = [], marcado = 0;
        function mostrar() {
            const o = select.selectedOptions[0], tem = !!o && o.value !== '';
            selo.textContent = tem && !/^Tod[oa]/.test(o.textContent.trim()) ? iniciais(o.textContent) : '';
            rotulo.textContent = tem ? o.textContent : vazio;
            caixa.classList.toggle('preenchido', tem);
        }
        function marcar(i) {
            const itens = lista.querySelectorAll('[role=option]');
            if (!itens.length) return;
            marcado = (i + itens.length) % itens.length;
            itens.forEach((el, k) => el.classList.toggle('marcado', k === marcado));
            busca.setAttribute('aria-activedescendant', itens[marcado].id);
            itens[marcado].scrollIntoView({ block: 'nearest' });
        }
        function filtrar() {
            const q = limpar(busca.value.trim());
            visiveis = opcoes.filter(o => limpar(o.textContent).includes(q));
            lista.textContent = '';
            visiveis.forEach((o, k) => {
                const item = novo('span', 'seletor-item');
                item.id = lista.id + '-' + k;
                item.setAttribute('role', 'option');
                item.setAttribute('aria-selected', o.selected);
                item.append(novo('i', '', iniciais(o.textContent)), novo('span', '', o.textContent), novo('em'));
                item.addEventListener('mousemove', () => marcar(k));
                item.addEventListener('click', () => escolher(o));
                lista.append(item);
            });
            if (!visiveis.length) lista.append(novo('span', 'seletor-nada', 'Nada encontrado.'));
            conta.textContent = visiveis.length + ' de ' + opcoes.length;
            marcar(q ? 0 : Math.max(0, visiveis.findIndex(o => o.selected)));
        }
        function abrir(sim, voltar) {
            painel.hidden = !sim;
            caixa.classList.toggle('aberto', sim);
            botao.setAttribute('aria-expanded', sim);
            if (sim) { busca.value = ''; filtrar(); busca.focus(); }
            else if (voltar) botao.focus();
        }
        function escolher(o) {
            select.value = o.value;
            erro.hidden = true;
            caixa.classList.remove('invalido');
            select.dispatchEvent(new Event('input', { bubbles: true }));
            select.dispatchEvent(new Event('change', { bubbles: true }));
            mostrar();
            abrir(false, true);
        }

        botao.addEventListener('click', () => abrir(painel.hidden, true));
        botao.addEventListener('keydown', ev => {
            if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') { ev.preventDefault(); abrir(true); }
        });
        // dentro de um <label>, o clique no painel não pode "clicar" no botão de novo
        painel.addEventListener('click', ev => ev.preventDefault());
        busca.addEventListener('input', ev => { ev.stopPropagation(); filtrar(); });
        busca.addEventListener('keydown', ev => {
            if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') { ev.preventDefault(); marcar(marcado + (ev.key === 'ArrowDown' ? 1 : -1)); }
            else if (ev.key === 'Enter') { ev.preventDefault(); if (visiveis[marcado]) escolher(visiveis[marcado]); }
            else if (ev.key === 'Escape') { ev.preventDefault(); abrir(false, true); }
            else if (ev.key === 'Tab') abrir(false, true);
        });
        document.addEventListener('click', ev => { if (!painel.hidden && !ev.composedPath().includes(caixa)) abrir(false); });
        select.addEventListener('invalid', ev => {
            ev.preventDefault();
            erro.hidden = false;
            caixa.classList.add('invalido');
            if (select.form.querySelector(':invalid') === select) botao.focus();
        });
        select.form?.addEventListener('reset', () => setTimeout(mostrar));
        mostrar();
    });
})();
