const $ = (s, el = document) => el.querySelector(s);
const brl = v => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

// Tema claro/escuro
$('#tema')?.addEventListener('click', () => {
    const t = document.documentElement.dataset.tema === 'claro' ? 'escuro' : 'claro';
    document.documentElement.dataset.tema = t;
    try { localStorage.setItem('tema', t); } catch (e) {}
});

// Máscaras de documentos e telefone
function mascarar(v, padrao) {
    let r = '', i = 0;
    for (const c of padrao) {
        if (i >= v.length) break;
        r += c === '#' ? v[i++] : c;
    }
    return r;
}
document.addEventListener('input', ev => {
    const el = ev.target, tipo = el.dataset?.mascara;
    if (!['cpf', 'cnpj', 'documento', 'fone'].includes(tipo)) return;
    let v = el.value.toUpperCase().replace(/[^0-9A-Z]/g, '');
    if (tipo === 'cpf' || tipo === 'fone') v = v.replace(/\D/g, '');
    const cpf = '###.###.###-##', cnpj = '##.###.###/####-##';
    if (tipo === 'fone') el.value = mascarar(v.slice(0, 11), v.length > 10 ? '(##) #####-####' : '(##) ####-####');
    else if (tipo === 'cpf') el.value = mascarar(v.slice(0, 11), cpf);
    else if (tipo === 'cnpj') el.value = mascarar(v.slice(0, 14), cnpj);
    else el.value = mascarar(v.slice(0, 14), v.length <= 11 && /^\d*$/.test(v) ? cpf : cnpj);
});

// Tela de venda: vários produtos e total em tempo real
const venda = $('#venda');
if (venda) {
    const lista = $('#itens');
    const calcular = () => {
        let total = 0;
        lista.querySelectorAll('.item').forEach(item => {
            const op = $('select', item).selectedOptions[0], qtd = $('input', item);
            const preco = Number(op?.dataset.preco || 0);
            if (op?.dataset.estoque) qtd.max = op.dataset.estoque; else qtd.removeAttribute('max');
            const sub = preco * Number(qtd.value || 0);
            $('output', item).textContent = brl(sub);
            total += sub;
        });
        $('#total').textContent = brl(total);
    };
    $('#adicionar').addEventListener('click', () => {
        const novo = lista.firstElementChild.cloneNode(true);
        $('select', novo).value = '';
        $('input', novo).value = 1;
        lista.appendChild(novo);
        calcular();
    });
    lista.addEventListener('click', ev => {
        if (ev.target.classList.contains('remover') && lista.children.length > 1) {
            ev.target.closest('.item').remove();
            calcular();
        }
    });
    venda.addEventListener('input', calcular);
    calcular();
}

document.querySelectorAll('[data-imprimir]').forEach(b => b.addEventListener('click', () => window.print()));

// Confirmação de exclusão + animação de carregamento
document.addEventListener('submit', ev => {
    const msg = ev.target.dataset.confirmar;
    if (msg && !confirm(msg)) return ev.preventDefault();
    if (ev.target.method === 'post') $('#carregando').classList.add('on');
});
window.addEventListener('pageshow', () => $('#carregando').classList.remove('on'));
