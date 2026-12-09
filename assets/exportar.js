// Exporta os dados da tela em Excel, CSV, Word, OpenDocument ou PDF
(() => {
    const baixar = (nome, conteudo, tipo) => {
        const url = URL.createObjectURL(new Blob([conteudo], { type: tipo }));
        const a = document.createElement('a');
        a.href = url;
        a.download = nome;
        a.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    };
    // texto que começa com = + - @ não pode virar fórmula
    const seguro = v => typeof v === 'string' && /^[=+\-@\t\r]/.test(v) ? "'" + v : v;
    const csv = linhas => '﻿' + linhas.map(l => l.map(v => {
        const t = typeof v === 'number' ? String(v).replace('.', ',') : String(seguro(v ?? ''));
        return /[";\r\n]/.test(t) ? '"' + t.replace(/"/g, '""') + '"' : t;
    }).join(';')).join('\r\n') + '\r\n';
    const html = v => String(v ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const br = v => typeof v === 'number' ? v.toLocaleString('pt-BR', { maximumFractionDigits: 2, minimumFractionDigits: Number.isInteger(v) ? 0 : 2 }) : v;

    function word(d) {
        const tabelas = Object.entries(d.abas).map(([nome, l]) => '<h2>' + html(nome) + '</h2><table>' + l.map((linha, i) =>
            '<tr>' + linha.map(v => i ? '<td>' + html(br(v)) + '</td>' : '<th>' + html(v) + '</th>').join('') + '</tr>').join('') + '</table>').join('');
        return '﻿<html><head><meta charset="utf-8"><style>body{font-family:Calibri,Arial;font-size:11pt}h1{color:#8e1e41}table{border-collapse:collapse;width:100%}th,td{border:1px solid #bbb;padding:5px 8px;text-align:left}th{background:#8e1e41;color:#fff}</style></head><body><h1>RISK · ' + html(d.titulo) + '</h1>' + tabelas + '</body></html>';
    }

    function planilha(d, formato) {
        if (!window.XLSX) return alert('Não foi possível carregar o gerador de Excel. Confira a internet ou use o formato CSV.');
        const livro = XLSX.utils.book_new();
        for (const [nome, linhas] of Object.entries(d.abas)) {
            const aba = XLSX.utils.aoa_to_sheet(linhas.map(l => l.map(seguro)));
            aba['!cols'] = linhas[0].map((_, c) => ({ wch: Math.min(60, Math.max(...linhas.map(l => String(l[c] ?? '').length)) + 3) }));
            XLSX.utils.book_append_sheet(livro, aba, nome.slice(0, 31));
        }
        XLSX.writeFile(livro, d.arquivo + '.' + formato);
    }

    document.querySelectorAll('.exportar').forEach(caixa => {
        const d = JSON.parse(caixa.querySelector('script').textContent);
        caixa.addEventListener('click', ev => {
            const formato = ev.target.dataset?.formato;
            if (!formato) return;
            caixa.querySelector('details').open = false;
            if (formato === 'pdf') return window.print();
            if (formato === 'doc') return baixar(d.arquivo + '.doc', word(d), 'application/msword');
            if (formato === 'csv') {
                const abas = Object.entries(d.abas);
                const linhas = abas.length === 1 ? abas[0][1] : abas.flatMap(([n, l]) => [[n], ...l, []]);
                return baixar(d.arquivo + '.csv', csv(linhas), 'text/csv;charset=utf-8');
            }
            planilha(d, formato);
        });
    });
    document.addEventListener('click', ev => document.querySelectorAll('.exportar details[open]').forEach(m => { if (!m.contains(ev.target)) m.open = false; }));
    window.risk = { baixar, csv };
})();
