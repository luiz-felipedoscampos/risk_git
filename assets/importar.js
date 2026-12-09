// Lê qualquer planilha, descobre sozinho as colunas e mostra a prévia antes de gravar
(() => {
    const raiz = document.getElementById('imp');
    if (!raiz) return;
    const el = id => document.getElementById('imp-' + id);
    const CAMPOS = {
        nome: ['Produto', ['produto', 'nome do produto', 'nome', 'descricao', 'descricao do produto', 'mercadoria', 'artigo', 'material', 'item', 'product', 'name', 'description']],
        quantidade: ['Quantidade', ['quantidade', 'qtd', 'qtde', 'qnt', 'qt', 'quant', 'estoque', 'saldo', 'estoque atual', 'unidades', 'qty', 'quantity', 'stock']],
        valor: ['Preço de venda', ['preco de venda', 'preco venda', 'valor de venda', 'valor venda', 'preco', 'valor unitario', 'preco unitario', 'valor', 'vlr', 'unitario', 'venda', 'price']],
        fornecedor: ['Fornecedor', ['fornecedor', 'distribuidor', 'supplier', 'vendor', 'fabricante', 'marca']],
        codigo: ['Código', ['codigo', 'cod', 'sku', 'referencia', 'ref', 'id']],
    };
    const ROTULO = { criar: 'Novo', atualizar: 'Atualiza', igual: 'Sem mudança', erro: 'Erro' };
    const norm = t => String(t ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/\(.*?\)/g, ' ').replace(/[^a-z0-9]+/g, ' ').trim();
    let abas = [], resultado = [], filtro = 'todas', gravado = false, pedido = 0;

    // qual coluna é o quê, pelo texto do cabeçalho
    function mapear(cabecalho) {
        const nomes = cabecalho.map(norm), mapa = {}, usadas = new Set();
        for (const exato of [true, false]) {
            for (const [campo, [, sinonimos]] of Object.entries(CAMPOS)) {
                if (campo in mapa) continue;
                for (const s of sinonimos) {
                    const i = nomes.findIndex((n, c) => !usadas.has(c) && n.length < 40 && (exato ? n === s : (' ' + n + ' ').includes(' ' + s + ' '))
                        && !(campo === 'valor' && /custo|compra|total/.test(n))
                        && !(campo === 'nome' && /codigo|^cod |fornecedor|marca|fabricante/.test(n)));
                    if (i >= 0) { mapa[campo] = i; usadas.add(i); break; }
                }
            }
        }
        return mapa;
    }
    // sem cabeçalho: adivinha pelo conteúdo
    function adivinhar(linhas) {
        const largura = Math.max(...linhas.map(l => l.length));
        const cols = [...Array(largura).keys()].map(c => {
            const v = linhas.slice(0, 60).map(l => String(l[c] ?? '').trim()).filter(Boolean);
            const numeros = v.filter(x => /^(r\$)?\s*-?[\d.,]+$/i.test(x));
            return { c, cheio: v.length, numerica: v.length && numeros.length / v.length > .8,
                letras: v.reduce((s, x) => s + (/[a-z]/i.test(x) ? x.length : 0), 0) / (v.length || 1),
                dinheiro: v.filter(x => /r\$|[.,]\d{1,2}$/i.test(x)).length };
        }).filter(x => x.cheio);
        const mapa = {};
        const texto = cols.filter(x => !x.numerica).sort((a, b) => b.letras - a.letras);
        if (texto[0]) mapa.nome = texto[0].c;
        const nums = cols.filter(x => x.numerica);
        const preco = [...nums].sort((a, b) => b.dinheiro - a.dinheiro || b.c - a.c)[0];
        if (preco) mapa.valor = preco.c;
        const qtd = nums.find(x => x !== preco && !x.dinheiro);
        if (qtd) mapa.quantidade = qtd.c;
        return mapa;
    }
    function analisar(arquivo, aba, linhas) {
        let melhor = -1, mapa = {};
        linhas.slice(0, 25).forEach((l, i) => {
            const m = mapear(l);
            if ('nome' in m && Object.keys(m).length > Object.keys(mapa).length) { melhor = i; mapa = m; }
        });
        if (melhor < 0) mapa = adivinhar(linhas);
        const largura = Math.max(...linhas.map(l => l.length));
        const cabecalho = [...Array(largura).keys()].map(c => String((melhor >= 0 ? linhas[melhor][c] : '') || 'Coluna ' + String.fromCharCode(65 + c % 26)));
        return { arquivo, aba, linhas, inicio: melhor + 1, cabecalho, mapa };
    }

    async function ler(arquivo) {
        if (arquivo.size > 5e6) throw new Error('arquivo maior que 5 MB');
        const bytes = new Uint8Array(await arquivo.arrayBuffer());
        let livro;
        if (/\.(csv|tsv|txt)$/i.test(arquivo.name) && !(bytes[0] === 0x50 && bytes[1] === 0x4b)) {
            let texto;
            if (bytes[0] === 0xff && bytes[1] === 0xfe) texto = new TextDecoder('utf-16le').decode(bytes);
            else try { texto = new TextDecoder('utf-8', { fatal: true }).decode(bytes); }
            catch { texto = new TextDecoder('windows-1252').decode(bytes); }
            const amostra = texto.split('\n').slice(0, 10).join('\n');
            const separador = [';', '\t', '|', ','].map(s => [s, amostra.split(s).length]).sort((a, b) => b[1] - a[1])[0][0];
            livro = XLSX.read(texto.replace(/^﻿/, ''), { type: 'string', raw: true, FS: separador });
        } else livro = XLSX.read(bytes, { type: 'array' });
        const achadas = [];
        for (const nome of livro.SheetNames) {
            const linhas = XLSX.utils.sheet_to_json(livro.Sheets[nome], { header: 1, raw: true, defval: '', blankrows: true });
            if (!linhas.some(l => l.some(v => v !== ''))) continue;
            const a = analisar(arquivo.name, livro.SheetNames.length > 1 ? nome : '', linhas);
            if ('nome' in a.mapa) achadas.push(a);
        }
        if (!achadas.length) throw new Error('não achei nenhuma coluna com nomes de produtos');
        return achadas;
    }

    function montarLinhas() {
        const saida = [];
        for (const a of abas) {
            if (a.falha) continue;
            for (let i = a.inicio; i < a.linhas.length; i++) {
                const l = a.linhas[i], item = { arquivo: a.aba ? a.arquivo + ' · ' + a.aba : a.arquivo, linha: i + 1 };
                for (const campo in CAMPOS) item[campo] = a.mapa[campo] >= 0 ? l[a.mapa[campo]] ?? '' : '';
                const vazio = ['nome', 'quantidade', 'valor'].every(c => String(item[c]).trim() === '');
                if (!vazio && !/^(sub)?total\b/i.test(String(item.nome).trim())) saida.push(item);
            }
        }
        return saida;
    }

    function erro(texto) { el('erro').textContent = texto; el('erro').hidden = !texto; }

    async function enviar(aplicar) {
        const meu = ++pedido, linhas = montarLinhas();
        el('confirmar').disabled = true;
        resultado = [];
        if (!linhas.length) return desenhar();
        const dados = new FormData();
        dados.set('csrf', raiz.querySelector('[name=csrf]').value);
        dados.set('linhas', JSON.stringify(linhas));
        dados.set('padrao', el('padrao').value);
        dados.set('atualizar', el('atualizar').checked ? '1' : '0');
        dados.set('aplicar', aplicar ? '1' : '0');
        el('confirmar').textContent = 'Aguarde...';
        try {
            const r = await (await fetch(raiz.dataset.url, { method: 'POST', body: dados })).json();
            if (meu !== pedido) return;
            if (r.erro) throw new Error(r.erro);
            resultado = r.linhas;
            gravado = aplicar;
            erro('');
        } catch (e) {
            if (meu !== pedido) return;
            erro(e instanceof SyntaxError ? 'A sessão pode ter expirado. Recarregue a página e tente de novo.' : e.message);
        }
        desenhar();
    }

    const novo = (tag, texto, classe) => { const n = document.createElement(tag); if (texto !== undefined) n.textContent = texto; if (classe) n.className = classe; return n; };
    const soma = a => resultado.filter(l => l.acao === a).length;

    function desenharArquivos() {
        el('arquivos').replaceChildren(...abas.map(a => {
            const caixa = novo('div', undefined, 'imp-arquivo' + (a.falha ? ' erro' : ''));
            const p = novo('p');
            p.append(novo('b', a.arquivo + (a.aba ? ' · ' + a.aba : '')), novo('small', a.falha || (a.inicio ? 'Cabeçalho na linha ' + a.inicio : 'Sem cabeçalho: colunas adivinhadas pelo conteúdo') + ' · confira as colunas'));
            caixa.append(p);
            if (!a.falha) {
                const grade = novo('div', undefined, 'imp-colunas');
                for (const [campo, [rotulo]] of Object.entries(CAMPOS)) {
                    const label = novo('label', rotulo), s = novo('select');
                    s.append(new Option('— não tem —', -1));
                    a.cabecalho.forEach((c, i) => s.append(new Option(c, i)));
                    s.value = a.mapa[campo] ?? -1;
                    s.onchange = () => { a.mapa[campo] = Number(s.value); enviar(false); };
                    label.append(s);
                    grade.append(label);
                }
                caixa.append(grade);
            }
            return caixa;
        }));
    }

    function desenhar() {
        el('previa').hidden = !abas.length;
        el('envio').hidden = gravado;
        el('depois').hidden = !gravado;
        el('arquivos').hidden = gravado;
        el('cancelar').hidden = !abas.length;
        const gravaveis = soma('criar') + soma('atualizar');
        el('confirmar').disabled = !gravaveis;
        el('confirmar').textContent = 'Confirmar' + (gravaveis ? ' (' + gravaveis + ')' : '');
        el('situacao').textContent = gravado ? 'Importação concluída: ' + gravaveis + ' produto(s) gravado(s)' : 'Prévia: nada foi gravado ainda';
        const cartoes = [['todas', gravado ? 'Linhas lidas' : 'Linhas', resultado.length], ['criar', gravado ? 'Criados' : 'Novos', soma('criar')], ['atualizar', gravado ? 'Atualizados' : 'Atualizam', soma('atualizar')], ['erro', gravado ? 'Não entraram' : 'Com erro', soma('erro')]];
        el('cartoes').replaceChildren(...cartoes.map(([k, r, n]) => {
            const b = novo('button', undefined, filtro === k ? 'ativo' : '');
            b.type = 'button';
            b.append(novo('strong', n), novo('span', r));
            b.onclick = () => { filtro = k; desenhar(); };
            return b;
        }));
        const lista = resultado.filter(l => filtro === 'todas' || l.acao === filtro);
        const linhas = lista.slice(0, 300).map(l => {
            const tr = novo('tr'), selo = novo('td');
            selo.append(novo('span', ROTULO[l.acao], 'imp-selo ' + l.acao));
            tr.append(novo('td', l.arquivo), novo('td', l.linha), novo('td', l.nome), selo, novo('td', l.mensagens.join('; ')));
            return tr;
        });
        if (!lista.length || lista.length > 300) {
            const td = novo('td', lista.length ? 'Mostrando 300 de ' + lista.length + ' linhas.' : 'Nenhuma linha nesse filtro.', 'vazio'), tr = novo('tr');
            td.colSpan = 5;
            tr.append(td);
            linhas.push(tr);
        }
        el('linhas').replaceChildren(...linhas);
    }

    async function escolher(arquivos) {
        if (!arquivos.length) return;
        if (!window.XLSX) return erro('Não foi possível carregar o leitor de planilhas. Confira a internet e recarregue a página.');
        erro('');
        gravado = false;
        filtro = 'todas';
        abas = [];
        for (const f of [...arquivos].slice(0, 20)) {
            try { abas.push(...await ler(f)); }
            catch (e) { abas.push({ arquivo: f.name, aba: '', falha: 'Não foi lido: ' + e.message, mapa: {} }); }
        }
        el('titulo').textContent = arquivos.length === 1 ? arquivos[0].name : arquivos.length + ' arquivos';
        el('dica').textContent = 'clique para trocar';
        desenharArquivos();
        await enviar(false);
    }

    function limpar() {
        pedido++;
        abas = []; resultado = []; gravado = false; filtro = 'todas';
        el('titulo').textContent = 'Solte aqui as suas planilhas';
        el('dica').textContent = 'ou clique para escolher · não precisa de modelo';
        erro('');
        desenhar();
    }

    const area = el('soltar'), entrada = el('arquivo');
    area.addEventListener('click', ev => { if (ev.target !== entrada) entrada.click(); });
    area.addEventListener('keydown', ev => { if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); entrada.click(); } });
    area.addEventListener('dragover', ev => { ev.preventDefault(); area.classList.add('arrastando'); });
    area.addEventListener('dragleave', () => area.classList.remove('arrastando'));
    area.addEventListener('drop', ev => { ev.preventDefault(); area.classList.remove('arrastando'); escolher(ev.dataTransfer.files); });
    entrada.addEventListener('change', () => { const f = [...entrada.files]; entrada.value = ''; escolher(f); });
    el('atualizar').addEventListener('change', () => abas.length && enviar(false));
    el('padrao').addEventListener('change', () => abas.length && enviar(false));
    el('confirmar').addEventListener('click', () => enviar(true));
    el('cancelar').addEventListener('click', limpar);
    el('nova').addEventListener('click', limpar);
    el('relatorio').addEventListener('click', () => {
        const seguro = t => { t = String(t); if (/^[=+\-@]/.test(t)) t = "'" + t; return '"' + t.replace(/"/g, '""') + '"'; };
        const texto = '﻿' + [['Arquivo', 'Linha', 'Produto', 'Situação', 'Observação'], ...resultado.map(l => [l.arquivo, l.linha, l.nome, l.acao === 'erro' ? 'Não entrou' : ROTULO[l.acao], l.mensagens.join('; ')])]
            .map(l => l.map(seguro).join(';')).join('\r\n');
        const a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob([texto], { type: 'text/csv;charset=utf-8' }));
        a.download = 'importacao-produtos.csv';
        a.click();
    });
})();
