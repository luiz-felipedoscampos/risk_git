// Lê a planilha de vendas, descobre as colunas pelo cabeçalho e mostra a prévia antes de gravar
(() => {
    const raiz = document.getElementById('impv');
    if (!raiz) return;
    const um = s => raiz.querySelector(s);
    const area = um('.soltar'), entrada = um('[type=file]'), botao = um('#imp-confirmar'), aviso = um('.aviso'), previa = um('h2').parentElement;
    const CAMPOS = {
        data: ['data da venda', 'data venda', 'data', 'emissao'],
        doc: ['cpf cnpj', 'cnpj cpf', 'cpf', 'cnpj', 'documento'],
        cliente: ['nome do cliente', 'cliente', 'nome'],
        vendedor: ['vendedor', 'funcionario', 'atendente', 'vendido por'],
        venda: ['venda', 'pedido', 'numero', 'comanda'],
        codigo: ['codigo', 'cod', 'sku'],
        produto: ['produto', 'descricao', 'item'],
        quantidade: ['quantidade', 'qtd', 'qtde', 'qte'],
        valor: ['valor unitario', 'preco unitario', 'preco', 'valor', 'vl unitario'],
        desconto: ['desconto'],
        pagamento: ['forma de pagamento', 'forma pagamento', 'pagamento', 'forma'],
    };
    const ROTULO = { criar: 'Nova', igual: 'Já existe', erro: 'Erro' };
    const norm = t => String(t ?? '').normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
    const moeda = n => n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
    let linhas = [];

    function mapear(cabecalho) {
        const nomes = cabecalho.map(norm), mapa = {};
        for (const [campo, sinonimos] of Object.entries(CAMPOS)) {
            for (const s of sinonimos) {
                const i = nomes.findIndex((n, c) => !Object.values(mapa).includes(c) && (' ' + n + ' ').includes(' ' + s + ' '));
                if (i >= 0) { mapa[campo] = i; break; }
            }
        }
        return mapa;
    }
    const servePara = m => 'quantidade' in m && ('produto' in m || 'codigo' in m) && ('doc' in m || 'cliente' in m) && 'data' in m;

    async function ler(arquivo) {
        if (!window.XLSX) throw new Error('O leitor de planilhas não carregou. Confira a internet.');
        if (arquivo.size > 5e6) throw new Error('Arquivo maior que 5 MB.');
        const bytes = new Uint8Array(await arquivo.arrayBuffer());
        let livro;
        if (/\.(csv|txt)$/i.test(arquivo.name)) {
            let texto;
            try { texto = new TextDecoder('utf-8', { fatal: true }).decode(bytes); }
            catch { texto = new TextDecoder('windows-1252').decode(bytes); }
            const topo = texto.split('\n')[0];
            const FS = [';', '\t', ','].sort((a, b) => topo.split(b).length - topo.split(a).length)[0];
            livro = XLSX.read((texto.charCodeAt(0) === 0xFEFF ? texto.slice(1) : texto), { type: 'string', raw: true, FS });
        } else livro = XLSX.read(bytes, { type: 'array' });
        // usa a primeira aba que tenha as colunas de uma venda (o arquivo exportado traz também um resumo)
        for (const nome of livro.SheetNames) {
            const tabela = XLSX.utils.sheet_to_json(livro.Sheets[nome], { header: 1, raw: true, defval: '' });
            const inicio = tabela.findIndex(l => servePara(mapear(l)));
            if (inicio < 0) continue;
            const mapa = mapear(tabela[inicio]);
            return tabela.slice(inicio + 1).map((l, i) => {
                const item = { linha: inicio + i + 2 };
                for (const campo in mapa) item[campo] = String(l[mapa[campo]] ?? '').trim();
                return item;
            }).filter(item => item.produto || item.codigo);
        }
        throw new Error('Não achei as colunas Data, Cliente (ou CPF/CNPJ), Produto e Quantidade no cabeçalho.');
    }

    // manda as vendas em lotes pequenos (uma venda nunca é dividida), para a internet e o servidor não engasgarem
    const LOTE = 150;
    function lotes() {
        const grupos = new Map();
        for (const l of linhas) {
            const k = l.venda ? 'V' + l.venda.toLowerCase() : 'L' + l.linha;
            if (!grupos.has(k)) grupos.set(k, []);
            grupos.get(k).push(l);
        }
        const saida = [];
        let atual = [];
        for (const g of grupos.values()) {
            if (atual.length && atual.length + g.length > LOTE) { saida.push(atual); atual = []; }
            atual.push(...g);
        }
        if (atual.length) saida.push(atual);
        return saida;
    }
    async function enviar(aplicar) {
        botao.disabled = true;
        const partes = lotes(), resultado = [];
        for (const [i, parte] of partes.entries()) {
            if (partes.length > 1) botao.textContent = (aplicar ? 'Gravando ' : 'Conferindo ') + (i + 1) + ' de ' + partes.length + '...';
            const dados = new FormData();
            dados.set('csrf', um('[name=csrf]').value);
            dados.set('linhas', JSON.stringify(parte));
            dados.set('aplicar', aplicar ? '1' : '0');
            dados.set('baixar', um('#imp-baixar').checked ? '1' : '0');
            dados.set('vendedor', um('#imp-vendedor').value);
            const r = await (await fetch(raiz.dataset.url, { method: 'POST', body: dados })).json()
                .catch(() => { throw new Error('O servidor não respondeu direito' + (i && aplicar ? '. As vendas dos lotes anteriores já foram gravadas; importe de novo para conferir o resto (as repetidas aparecem como Já existe)' : '') + '.'); });
            if (r.erro) throw new Error(r.erro + (i && aplicar ? ' As vendas dos lotes anteriores já foram gravadas.' : ''));
            resultado.push(...r.linhas);
        }
        const novas = resultado.filter(l => l.acao === 'criar');
        const soma = novas.reduce((s, l) => s + l.total, 0);
        um('h2').textContent = aplicar
            ? 'Importação concluída: ' + novas.length + (novas.length === 1 ? ' venda gravada' : ' vendas gravadas') + ', ' + moeda(soma)
            : 'Prévia: nada foi gravado ainda. ' + novas.length + ' de ' + resultado.length + (resultado.length === 1 ? ' venda está' : ' vendas estão') + ' prontas para gravar.';
        um('tbody').replaceChildren(...resultado.map(l => {
            const tr = document.createElement('tr');
            for (const v of ['#' + l.venda, l.data, l.cliente, l.itens, l.acao === 'erro' ? '' : moeda(l.total), '', l.mensagens.join('; ')]) tr.append(Object.assign(document.createElement('td'), { textContent: v }));
            tr.children[3].className = tr.children[4].className = 'num';
            tr.children[5].replaceChildren(Object.assign(document.createElement('span'), { className: 'imp-selo ' + l.acao, textContent: ROTULO[l.acao] }));
            return tr;
        }));
        previa.hidden = false;
        botao.disabled = aplicar || !novas.length;
        botao.textContent = aplicar ? 'Concluído' : 'Confirmar (' + novas.length + ')';
    }
    const falhar = e => {
        aviso.textContent = e instanceof SyntaxError ? 'A sessão pode ter expirado. Recarregue a página.' : e.message;
        aviso.hidden = false;
        botao.textContent = 'Confirmar';
        botao.disabled = !linhas.length;
    };
    async function escolher(arquivo) {
        if (!arquivo) return;
        aviso.hidden = previa.hidden = true;
        botao.disabled = true;
        botao.textContent = 'Confirmar';
        try {
            linhas = await ler(arquivo);
            if (!linhas.length) throw new Error('A planilha não tem linhas para importar.');
            area.querySelector('b').textContent = arquivo.name;
            await enviar(false);
        } catch (e) { falhar(e); }
    }
    // mudou uma opção depois de escolher o arquivo: confere de novo
    for (const campo of ['#imp-baixar', '#imp-vendedor']) um(campo).addEventListener('change', () => { if (linhas.length && botao.textContent !== 'Concluído') enviar(false).catch(falhar); });

    um('#imp-modelo').addEventListener('click', () => {
        if (!window.XLSX) return falhar(new Error('O gerador de Excel não carregou. Confira a internet.'));
        const cab = ['Venda', 'Data', 'CPF/CNPJ', 'Cliente', 'Vendedor', 'Produto', 'Quantidade', 'Valor unitário', 'Desconto', 'Pagamento'];
        const modelo = XLSX.utils.aoa_to_sheet([cab,
            [1, '05/12/2026', '000.000.000-00', 'Nome do cliente (opcional)', 'Administrador', 'Nome do produto cadastrado', 2, 150, 10, 'Pix'],
            [1, '05/12/2026', '000.000.000-00', '', '', 'Outro produto cadastrado', 1, '', '', ''],
            [2, '06/12/2026', '111.111.111-11', '', 'Nome de um funcionário', 'Nome do produto cadastrado', 1, '', '', 'Cartão de crédito']]);
        modelo['!cols'] = cab.map((c, i) => ({ wch: [8, 12, 18, 26, 22, 28, 12, 14, 10, 18][i] }));
        const ajuda = XLSX.utils.aoa_to_sheet([['Como preencher'],
            ['Uma linha por produto vendido. As linhas com o mesmo número em Venda viram uma só venda.'],
            ['Data: 05/12/2026. CPF/CNPJ: o do cliente já cadastrado (ou deixe vazio e escreva o nome exato em Cliente).'],
            ['Vendedor: nome de um funcionário cadastrado ou Administrador. Vazio = vendedor padrão escolhido na importação.'],
            ['Produto: o nome exato do cadastro (ou o código, como RSK-0012, em uma coluna Código).'],
            ['Valor unitário: vazio = preço atual do produto. Desconto: em reais, para a venda inteira (basta na primeira linha dela).'],
            ['Pagamento: Pix, Dinheiro, Cartão de débito ou Cartão de crédito. Vazio = Pix.'],
            ['Apague as linhas de exemplo antes de importar.']]);
        ajuda['!cols'] = [{ wch: 110 }];
        const livro = XLSX.utils.book_new();
        XLSX.utils.book_append_sheet(livro, modelo, 'Vendas');
        XLSX.utils.book_append_sheet(livro, ajuda, 'Como preencher');
        XLSX.writeFile(livro, 'modelo-importar-vendas-risk.xlsx');
    });

    area.addEventListener('dragover', ev => { ev.preventDefault(); area.classList.add('arrastando'); });
    area.addEventListener('dragleave', () => area.classList.remove('arrastando'));
    area.addEventListener('drop', ev => { ev.preventDefault(); area.classList.remove('arrastando'); escolher(ev.dataTransfer.files[0]); });
    entrada.addEventListener('change', () => { const f = entrada.files[0]; entrada.value = ''; escolher(f); });
    botao.addEventListener('click', () => enviar(true).catch(falhar));
})();
