// Telas de vendas: busca nas listas, filtro de mês e carrinho da nova venda
(() => {
    const semAcento = t => t.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    document.querySelectorAll('[data-procura]').forEach(campo => {
        campo.addEventListener('input', () => {
            const termo = semAcento(campo.value.trim());
            document.querySelectorAll(campo.dataset.procura + ' [data-texto]').forEach(x => x.hidden = !semAcento(x.dataset.texto).includes(termo));
        });
        campo.addEventListener('keydown', ev => { if (ev.key === 'Enter') ev.preventDefault(); });
    });
    document.querySelectorAll('[data-enviar]').forEach(c => c.addEventListener('change', () => c.form.submit()));

    const pdv = document.getElementById('pdv');
    if (!pdv) return;
    const brl = v => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
    const lista = document.getElementById('itens-carrinho'), falta = document.getElementById('falta');
    const produtos = new Map([...pdv.querySelectorAll('.produto')].map(b => [b.dataset.id, b]));
    const carrinho = new Map();

    function definir(id, qtd) {
        const b = produtos.get(id);
        if (!b) return;
        qtd = Math.min(qtd, Number(b.dataset.estoque));
        if (qtd > 0) carrinho.set(id, qtd); else carrinho.delete(id);
        falta.textContent = '';
        desenhar();
    }
    function criar(tag, classe, texto) {
        const x = document.createElement(tag);
        if (classe) x.className = classe;
        if (texto !== undefined) x.textContent = texto;
        return x;
    }
    function botao(texto, rotulo, acao, id, classe) {
        const x = criar('button', classe, texto);
        x.type = 'button'; x.setAttribute('aria-label', rotulo);
        x.dataset.acao = acao; x.dataset.id = id;
        return x;
    }
    function oculto(nome, valor) {
        const x = criar('input');
        x.type = 'hidden'; x.name = nome; x.value = valor;
        return x;
    }
    function desenhar() {
        let total = 0;
        lista.replaceChildren();
        for (const [id, qtd] of carrinho) {
            const d = produtos.get(id).dataset, sub = Number(d.preco) * qtd;
            total += sub;
            const linha = criar('div', 'linha'), passo = criar('div', 'passo');
            const mais = botao('+', 'Aumentar ' + d.nome, 'mais', id);
            mais.disabled = qtd >= Number(d.estoque);
            passo.append(botao('−', 'Diminuir ' + d.nome, 'menos', id), criar('span', '', qtd), mais);
            linha.append(criar('span', '', d.nome), criar('b', '', brl(sub)), passo,
                botao('remover', 'Remover ' + d.nome, 'tirar', id, 'tirar'), oculto('produto[]', id), oculto('qtd[]', qtd));
            lista.append(linha);
        }
        if (!carrinho.size) lista.append(criar('p', '', 'Clique nos produtos para adicionar.'));
        document.getElementById('total-venda').textContent = brl(total);
        produtos.forEach((b, id) => {
            b.classList.toggle('no-carrinho', carrinho.has(id));
            if (carrinho.has(id)) b.dataset.qtd = carrinho.get(id); else delete b.dataset.qtd;
        });
    }

    produtos.forEach((b, id) => b.addEventListener('click', () => definir(id, (carrinho.get(id) || 0) + 1)));
    lista.addEventListener('click', ev => {
        const x = ev.target.closest('[data-acao]');
        if (!x) return;
        const atual = carrinho.get(x.dataset.id) || 0;
        definir(x.dataset.id, x.dataset.acao === 'mais' ? atual + 1 : x.dataset.acao === 'menos' ? atual - 1 : 0);
    });
    pdv.addEventListener('change', () => falta.textContent = '');
    pdv.addEventListener('submit', ev => {
        const pendente = !pdv.querySelector('[name=id_funcionario]:checked') ? 'Escolha quem está vendendo.'
            : !pdv.querySelector('[name=id_cliente]:checked') ? 'Escolha o cliente.'
            : !carrinho.size ? 'Adicione pelo menos um produto.' : '';
        if (!pendente) return;
        ev.preventDefault(); ev.stopImmediatePropagation();
        falta.textContent = pendente;
    });
    Object.entries(JSON.parse(pdv.dataset.escolhidos)).forEach(([id, q]) => { const b = produtos.get(id); if (b && q > 0) carrinho.set(id, Math.min(q, Number(b.dataset.estoque))); });
    desenhar();
})();
