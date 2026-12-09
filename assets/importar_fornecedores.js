// Lê a planilha de clientes ou fornecedores, descobre as colunas pelo cabeçalho e mostra a prévia antes de gravar
(() => {
    const raiz = document.getElementById('impf');
    if (!raiz) return;
    const um = s => raiz.querySelector(s);
    const area = um('.soltar'), entrada = um('[type=file]'), botao = um('button'), aviso = um('.aviso'), previa = um('h2').parentElement;
    const CAMPOS = {
        cpf_cnpj: ['cnpj cpf', 'cpf cnpj', 'cnpj', 'cpf', 'documento'],
        nome: ['nome razao social', 'razao social', 'nome fantasia', 'nome', 'fornecedor', 'cliente', 'empresa'],
        telefone: ['telefone', 'celular', 'fone', 'contato telefonico', 'whatsapp'],
        endereco: ['endereco completo', 'endereco', 'logradouro'],
        responsavel: ['responsavel', 'contato', 'representante'],
        rg: ['rg'],
    };
    const ROTULO = { criar: 'Novo', atualizar: 'Atualiza', igual: 'Sem mudança', erro: 'Erro' };
    const norm = t => String(t ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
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
            livro = XLSX.read(texto.replace(/^﻿/, ''), { type: 'string', raw: true, FS });
        } else livro = XLSX.read(bytes, { type: 'array' });
        const tabela = XLSX.utils.sheet_to_json(livro.Sheets[livro.SheetNames[0]], { header: 1, raw: true, defval: '' });
        const inicio = tabela.slice(0, 20).findIndex(l => { const m = mapear(l); return 'cpf_cnpj' in m && 'nome' in m; });
        if (inicio < 0) throw new Error('Não achei as colunas de CNPJ/CPF e Nome no cabeçalho.');
        const mapa = mapear(tabela[inicio]);
        return tabela.slice(inicio + 1).map((l, i) => {
            const item = { linha: inicio + i + 2 };
            for (const campo in mapa) item[campo] = String(l[mapa[campo]] ?? '').trim();
            return item;
        }).filter(item => item.nome || item.cpf_cnpj);
    }
    async function enviar(aplicar) {
        const dados = new FormData();
        dados.set('csrf', um('[name=csrf]').value);
        dados.set('linhas', JSON.stringify(linhas));
        dados.set('aplicar', aplicar ? '1' : '0');
        botao.disabled = true;
        const r = await (await fetch(raiz.dataset.url, { method: 'POST', body: dados })).json();
        if (r.erro) throw new Error(r.erro);
        const total = r.linhas.filter(l => l.acao === 'criar' || l.acao === 'atualizar').length;
        um('h2').textContent = aplicar ? 'Importação concluída: ' + total + ' ' + (raiz.dataset.item || 'fornecedor(es)') + ' gravado(s)' : 'Prévia: nada foi gravado ainda';
        um('tbody').replaceChildren(...r.linhas.map(l => {
            const tr = document.createElement('tr');
            for (const v of [l.linha, l.nome, l.doc, ROTULO[l.acao], l.mensagem]) tr.append(Object.assign(document.createElement('td'), { textContent: v }));
            const selo = Object.assign(document.createElement('span'), { className: 'imp-selo ' + l.acao, textContent: ROTULO[l.acao] });
            tr.children[3].replaceChildren(selo);
            return tr;
        }));
        previa.hidden = false;
        botao.disabled = aplicar || !total;
        botao.textContent = aplicar ? 'Concluído' : 'Confirmar (' + total + ')';
    }
    const falhar = e => {
        aviso.textContent = e instanceof SyntaxError ? 'A sessão pode ter expirado. Recarregue a página.' : e.message;
        aviso.hidden = false;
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
    area.addEventListener('dragover', ev => { ev.preventDefault(); area.classList.add('arrastando'); });
    area.addEventListener('dragleave', () => area.classList.remove('arrastando'));
    area.addEventListener('drop', ev => { ev.preventDefault(); area.classList.remove('arrastando'); escolher(ev.dataTransfer.files[0]); });
    entrada.addEventListener('change', () => { const f = entrada.files[0]; entrada.value = ''; escolher(f); });
    botao.addEventListener('click', () => enviar(true).catch(falhar));
})();
