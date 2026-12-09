// Preenche o endereço a partir do CEP (API ViaCEP; se ela falhar, tenta a BrasilAPI).
// Vale para todo formulário que tenha o campo "endereco".
(() => {
    const FONTES = [
        { url: c => `https://viacep.com.br/ws/${c}/json/`, ler: d => d.erro ? null : { rua: d.logradouro, bairro: d.bairro, cidade: d.localidade, uf: d.uf } },
        { url: c => `https://brasilapi.com.br/api/cep/v1/${c}`, ler: d => ({ rua: d.street, bairro: d.neighborhood, cidade: d.city, uf: d.state }) },
    ];

    async function buscar(cep, sinal) {
        let falhou = false;
        for (const f of FONTES) {
            try {
                const r = await fetch(f.url(cep), { signal: AbortSignal.any ? AbortSignal.any([sinal, AbortSignal.timeout(8000)]) : sinal });
                if (r.status === 404) continue;
                if (!r.ok) throw new Error(r.status);
                const d = f.ler(await r.json());
                if (d) return d;
            } catch (e) {
                if (sinal.aborted) throw e;
                falhou = true;
            }
        }
        if (falhou) throw new Error('indisponível');
        return null; // nenhuma fonte conhece o CEP
    }

    function campo(rotulo, atributos) {
        const label = document.createElement('label'), input = document.createElement('input');
        label.append(rotulo, input);
        Object.entries(atributos).forEach(([k, v]) => input.setAttribute(k, v));
        return [label, input]; // sem "name": só ajuda a montar o endereço, não vai para o banco
    }

    document.querySelectorAll('input[name="endereco"]').forEach(endereco => {
        const [lCep, cep] = campo('CEP', { inputmode: 'numeric', maxlength: 9, placeholder: '00000-000', autocomplete: 'off' });
        const [lNum, numero] = campo('Número / complemento', { maxlength: 40, placeholder: 'Ex.: 100, sala 2', autocomplete: 'off' });
        const status = document.createElement('small');
        status.className = 'cnpj-status';
        status.setAttribute('aria-live', 'polite');
        status.textContent = 'Digite o CEP para preencher o endereço.';
        lCep.append(status);
        endereco.closest('label').before(lCep, lNum);

        let dados = null, ultimo = '', pedido = null;
        const avisar = (texto, tipo = '') => { status.textContent = texto; status.dataset.tipo = tipo; };

        function montar() {
            if (!dados) return;
            const linha = [dados.rua, numero.value.trim()].filter(Boolean).join(', ');
            const texto = [linha, dados.bairro, `${dados.cidade}/${dados.uf}`, `CEP ${cep.value}`].filter(Boolean).join(' - ');
            endereco.value = endereco.maxLength > 0 ? texto.slice(0, endereco.maxLength) : texto;
        }

        cep.addEventListener('input', async () => {
            const n = cep.value.replace(/\D/g, '').slice(0, 8);
            cep.value = n.length > 5 ? `${n.slice(0, 5)}-${n.slice(5)}` : n;
            if (n === ultimo) return;
            ultimo = n;
            dados = null;
            pedido?.abort();
            if (n.length !== 8) return avisar('Digite o CEP para preencher o endereço.');
            const atual = pedido = new AbortController();
            avisar('Buscando o endereço…');
            try {
                const d = await buscar(n, atual.signal);
                if (atual !== pedido) return;
                if (!d) return avisar('CEP não encontrado. Confira os números.', 'erro');
                dados = d;
                montar();
                avisar(d.rua ? 'Endereço preenchido. Informe o número.' : 'CEP geral da cidade: complete a rua no endereço.', 'ok');
                if (d.rua) numero.focus();
            } catch (e) {
                if (atual !== pedido) return;
                avisar('Consulta de CEP indisponível agora. Preencha o endereço à mão.', 'erro');
                ultimo = '';
            }
        });
        numero.addEventListener('input', montar);
        endereco.addEventListener('input', ev => { if (ev.isTrusted) dados = null; }); // editou à mão: não sobrescreve mais
        [cep, numero].forEach(i => i.addEventListener('keydown', ev => { if (ev.key === 'Enter') ev.preventDefault(); }));
    });
})();
