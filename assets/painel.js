// Dashboard: indicadores, gráfico comparativo, rosca e rankings
(() => {
    const painel = document.getElementById('painel');
    if (!painel) return;
    const el = id => document.getElementById(id);
    const dados = JSON.parse(painel.dataset.painelDados);
    const brl = v => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
    const curto = v => v >= 1000 ? (v / 1000).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + ' mil' : String(Math.round(v));
    const esc = t => String(t).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const MESES = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];

    const [A, M, D] = dados.hoje.split('-').map(Number);
    const iso = (a, m, d) => new Date(Date.UTC(a, m - 1, d)).toISOString().slice(0, 10);
    const mover = (data, anos) => { const [a, m, d] = data.split('-').map(Number); return iso(a + anos, m, d); };
    const amanha = iso(A, M, D + 1);
    const comparar = true; // sempre compara com os 12 meses anteriores

    // Intervalos [ini, fim) do período atual, do anterior e de cada ponto do gráfico
    function recortes() {
        const pontos = [];
        const anos = -1, titulo = 'Vendas nos últimos 12 meses';
        for (let i = 11; i >= 0; i--) {
            const ini = iso(A, M - i, 1), fim = iso(A, M - i + 1, 1);
            pontos.push({ rotulo: MESES[Number(ini.slice(5, 7)) - 1], ini, fim: fim < amanha ? fim : amanha });
        }
        pontos.forEach(p => p.antes = { ini: mover(p.ini, anos), fim: mover(p.fim, anos) });
        const atual = { ini: pontos[0].ini, fim: amanha };
        const anterior = { ini: pontos[0].antes.ini, fim: mover(amanha, anos) };
        return { pontos, atual, anterior, titulo };
    }

    const entre = (lista, r) => lista.filter(l => l[0] >= r.ini && l[0] < r.fim);
    function medir(vendas) {
        const faturamento = vendas.reduce((s, v) => s + v[2], 0);
        return { faturamento, vendas: vendas.length, ticket: vendas.length ? faturamento / vendas.length : 0 };
    }
    function agrupar(lista, chave) {
        const g = new Map();
        for (const i of lista) {
            const k = chave(i), x = g.get(k) || { nome: k, qtd: 0, total: 0 };
            x.qtd += i.qtd; x.total += i.total; g.set(k, x);
        }
        return [...g.values()].sort((a, b) => b.total - a.total);
    }

    // Curva suave que não ultrapassa os valores (interpolação monotônica)
    function curva(p) {
        if (p.length < 2) return '';
        const inc = p.slice(1).map((q, i) => (q[1] - p[i][1]) / (q[0] - p[i][0]));
        const t = p.map((_, i) => i === 0 ? inc[0] : i === p.length - 1 ? inc[i - 1] : inc[i - 1] * inc[i] <= 0 ? 0 : 2 / (1 / inc[i - 1] + 1 / inc[i]));
        return p.slice(1).reduce((s, q, i) => {
            const h = (q[0] - p[i][0]) / 3;
            return s + ` C${p[i][0] + h},${p[i][1] + t[i] * h} ${q[0] - h},${q[1] - t[i + 1] * h} ${q[0]},${q[1]}`;
        }, `M${p[0][0]},${p[0][1]}`);
    }
    function miniatura(vals) {
        const max = Math.max(1, ...vals);
        const p = vals.map((v, i) => [2 + i * 296 / (vals.length - 1), 38 - v / max * 34]);
        return `<svg viewBox="0 0 300 42" preserveAspectRatio="none" aria-hidden="true"><path d="${curva(p)}"/></svg>`;
    }

    // Barras por mês: trilho claro atrás, barra arredondada, maior mês em destaque, média tracejada e balão ao passar o mouse
    function grafico(pontos, vals) {
        const caixa = el('linhas');
        const L = Math.max(caixa.clientWidth, 260), H = 310, e = 54, dir = 8, t = 36, b = 28, n = vals.length;
        const max = Math.max(1, ...vals) * 1.1;
        const larg = (L - e - dir) / n, bw = Math.min(40, larg * 0.6);
        const x = i => e + larg * (i + 0.5), y = v => t + (H - t - b) * (1 - v / max);
        const total = vals.reduce((s, v) => s + v, 0), media = total / n;
        const pico = vals.indexOf(Math.max(...vals));
        const legenda = `<div class="legenda"><span><i class="k-pico"></i>Maior mês: ${pontos[pico].rotulo}</span><span><i class="k-barra"></i>Demais meses</span><span><i class="tracejado"></i>Média: ${brl(media)}</span></div>`;
        let s = `<svg viewBox="0 0 ${L} ${H}" role="img" aria-label="${el('titulo-grafico').textContent}"><defs>`
            + '<linearGradient id="gb" x1="0" y1="0" x2="0" y2="1"><stop class="b0" offset="0"/><stop class="b1" offset="1"/></linearGradient>'
            + '<linearGradient id="gp" x1="0" y1="0" x2="0" y2="1"><stop class="p0" offset="0"/><stop class="p1" offset="1"/></linearGradient></defs>';
        for (let k = 0; k <= 4; k++) {
            const v = max * k / 4;
            s += `<line class="grade-y" x1="${e}" x2="${L - dir}" y1="${y(v)}" y2="${y(v)}"/><text x="${e - 10}" y="${y(v) + 4}" text-anchor="end">${k ? curto(v) : '0'}</text>`;
        }
        const salto = larg >= 24 ? 1 : 2;
        pontos.forEach((p, i) => {
            const topo = y(vals[i]), base = y(0), h = base - topo, r = Math.min(bw / 2, h / 2), x0 = x(i) - bw / 2, x1 = x(i) + bw / 2;
            s += `<rect class="trilho-b" x="${x0}" y="${t - 6}" width="${bw}" height="${base - t + 6}" rx="${bw / 2}"/>`;
            if (vals[i] > 0) s += `<path class="barra${i === pico ? ' pico' : ''}" d="M${x0},${base}V${topo + r}A${r},${r} 0 0 1 ${x0 + r},${topo}H${x1 - r}A${r},${r} 0 0 1 ${x1},${topo + r}V${base}Z"/>`;
            if (vals[i] > 0) s += `<text class="valor${i === pico ? ' pico' : ''}" data-i="${i}" x="${x(i)}" y="${topo - 9}" text-anchor="middle">${curto(vals[i])}</text>`;
            if ((n - 1 - i) % salto === 0) s += `<text class="mes${i === n - 1 ? ' agora' : ''}" x="${x(i)}" y="${H - 8}" text-anchor="middle">${p.rotulo}</text>`;
        });
        s += `<line class="media" x1="${e}" x2="${L - dir}" y1="${y(media)}" y2="${y(media)}"/>`;
        pontos.forEach((p, i) => s += `<rect class="alvo" data-i="${i}" tabindex="0" aria-label="${p.rotulo}: ${brl(vals[i])}" x="${x(i) - larg / 2}" y="${t - 14}" width="${larg}" height="${y(0) - t + 14}"/>`);
        caixa.innerHTML = legenda + s + '</svg><div id="balao" hidden></div>';
        caixa.classList.toggle('apertado', larg < 46);
        const balao = el('balao'), svg = caixa.querySelector('svg');
        function mostrar(i) {
            const pct = total ? Math.round(vals[i] / total * 100) : 0, dif = media ? Math.round((vals[i] - media) / media * 100) : 0;
            balao.innerHTML = `<small>${pontos[i].rotulo}</small><b>${brl(vals[i])}</b><small>${pct}% do total</small><small class="${dif < 0 ? 'abaixo' : 'acima'}">${dif >= 0 ? '+' : ''}${dif}% da média</small>`;
            balao.hidden = false;
            balao.style.left = Math.min(Math.max(x(i) - 66, 0), L - 132) + 'px';
            balao.style.top = Math.max(svg.offsetTop, svg.offsetTop + y(vals[i]) - balao.offsetHeight - 22) + 'px';
            caixa.querySelectorAll('.valor').forEach(v => v.classList.toggle('sel', Number(v.dataset.i) === i));
        }
        const esconder = () => { balao.hidden = true; caixa.querySelectorAll('.valor.sel').forEach(v => v.classList.remove('sel')); };
        caixa.querySelectorAll('.alvo').forEach(a => {
            ['mouseenter', 'focus', 'click'].forEach(ev => a.addEventListener(ev, () => mostrar(Number(a.dataset.i))));
            a.addEventListener('blur', esconder);
        });
        caixa.addEventListener('mouseleave', esconder);
    }

    function rosca(fornecedores, qtdVendas) {
        const total = fornecedores.reduce((s, f) => s + f.total, 0);
        if (!total) { el('rosca').innerHTML = '<p class="vazio">Sem vendas no período.</p>'; return; }
        const partes = fornecedores.slice(0, 3);
        const resto = fornecedores.slice(3).reduce((s, f) => s + f.total, 0);
        if (resto) partes.push({ nome: 'Outros', total: resto });
        const C = 2 * Math.PI * 46;
        let ini = 0, arcos = '', legenda = '';
        partes.forEach((f, i) => {
            const fatia = f.total / total, tam = Math.max(0, fatia * C - (partes.length > 1 ? 3 : 0));
            arcos += `<circle class="f${i}" cx="60" cy="60" r="46" stroke-dasharray="${tam} ${C}" stroke-dashoffset="${-ini * C}"/>`;
            legenda += `<li title="${brl(f.total)}"><i class="f${i}"></i><span>${esc(f.nome)}</span><b>${Math.round(fatia * 100)}%</b></li>`;
            ini += fatia;
        });
        el('rosca').innerHTML = `<div class="anel"><svg viewBox="0 0 120 120" aria-hidden="true">${arcos}</svg><div><b>${qtdVendas}</b><small>vendas</small></div></div><ul>${legenda}</ul>`;
    }

    function ranking(id, lista, detalhe) {
        el(id).innerHTML = lista.length ? lista.map(x => `<li><span>${esc(x.nome)}<small>${detalhe(x)}</small></span><b>${brl(x.total)}</b><i style="width:${x.total / lista[0].total * 100}%"></i></li>`).join('') : '<p class="vazio">Sem vendas no período.</p>';
    }

    function desenhar() {
        const { vendas, itens } = dados;
        const { pontos, atual, anterior, titulo } = recortes();
        const doPeriodo = entre(vendas, atual);
        const agora = medir(doPeriodo), antes = medir(entre(vendas, anterior));
        const serie = pontos.map(p => medir(entre(vendas, p)));
        
        painel.querySelectorAll('[data-ind]').forEach(card => {
            const k = card.dataset.ind, v = card.querySelector('.variacao');
            card.querySelector('strong').textContent = k === 'vendas' ? agora[k] : brl(agora[k]);
            card.querySelector('.mini').innerHTML = miniatura(serie.map(s => s[k]));
            v.hidden = !comparar || !antes[k];
            if (!v.hidden) {
                const pct = Math.round((agora[k] - antes[k]) / antes[k] * 100);
                v.textContent = `${pct >= 0 ? '▲ +' : '▼ '}${pct}%`;
                v.classList.toggle('queda', pct < 0);
            }
        });

        el('titulo-grafico').textContent = titulo;
        el('sub-grafico').textContent = `Total ${brl(serie.reduce((s, p) => s + p.faturamento, 0))}. A linha tracejada é a média mensal.`;
        if (!el('g-vendas').hidden) grafico(pontos, serie.map(s => s.faturamento));

        const itensPeriodo = entre(itens, atual).map(i => ({ produto: i[2], fornecedor: i[3], qtd: i[4], total: i[5] }));
        rosca(agrupar(itensPeriodo, i => i.fornecedor), doPeriodo.length);
        const maior = doPeriodo.reduce((m, v) => !m || v[2] > m[2] ? v : m, null);
        el('maior').innerHTML = maior ? `<span>Maior venda do período</span><b>${brl(maior[2])}</b><a class="link" href="index.php?p=comprovante&id=${maior[3]}">${esc(maior[4])}, venda ${maior[3]}</a>` : '';
        ranking('rank-produtos', agrupar(itensPeriodo, i => i.produto).slice(0, 5), x => `${x.qtd} un.`);
        ranking('rank-vendedores', agrupar(doPeriodo.map(v => ({ nome: dados.func[v[1]], qtd: 1, total: v[2] })), v => v.nome), x => `${x.qtd} ${x.qtd === 1 ? 'venda' : 'vendas'}`);
    }

    function ativar(grupo, botao) { grupo.querySelectorAll('button').forEach(b => b.classList.toggle('ativo', b === botao)); }
    el('guias').addEventListener('click', ev => {
        const g = ev.target.dataset.guia;
        if (!g) return;
        ativar(ev.currentTarget, ev.target);
        painel.querySelectorAll('.guia-conteudo').forEach(c => c.hidden = c.id !== 'g-' + g);
        desenhar();
    });
    document.addEventListener('click', ev => document.querySelectorAll('.novo[open]').forEach(d => { if (!d.contains(ev.target)) d.open = false; }));
    window.addEventListener('resize', desenhar);
    desenhar();
})();
