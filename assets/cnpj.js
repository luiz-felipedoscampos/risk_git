// Preenche o cadastro a partir do CNPJ, com os dados abertos da Receita Federal (via BrasilAPI).
// A consulta só acontece quando a pessoa digita um CNPJ completo e válido. CPF não é consultado.
(() => {
    const API = 'https://brasilapi.com.br/api/cnpj/v1/';
    const campoDoc = 'input[data-mascara="documento"], input[data-mascara="cnpj"]';

    function cnpjValido(c) {
        if (!/^[0-9A-Z]{12}\d{2}$/.test(c) || /^(\d)\1{13}$/.test(c)) return false;
        const pesos = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        return [12, 13].every(t => {
            let s = 0;
            for (let i = 0; i < t; i++) s += (c.charCodeAt(i) - 48) * pesos[13 - t + i];
            return Number(c[t]) === (s % 11 < 2 ? 0 : 11 - s % 11);
        });
    }

    function dadosDoCadastro(d) {
        const rua = [d.descricao_tipo_de_logradouro, d.logradouro].filter(Boolean).join(' ');
        const linha = [rua, d.numero, d.complemento].filter(Boolean).join(', ');
        const cidade = [d.municipio, d.uf].filter(Boolean).join('/');
        const cep = String(d.cep || '').replace(/\D/g, '').replace(/^(\d{5})(\d{3})$/, 'CEP $1-$2');
        const fone = String(d.ddd_telefone_1 || '').replace(/\D/g, '');
        return {
            nome: d.razao_social,
            razao_social: d.razao_social,
            nome_fantasia: d.nome_fantasia || d.razao_social,
            endereco: [linha, d.bairro, cidade, cep].filter(Boolean).join(' - '),
            telefone: /^\d{10,11}$/.test(fone) ? fone : '',
            email: (d.email || '').toLowerCase(),
            responsavel: d.qsa?.[0]?.nome_socio,
        };
    }

    // apaga só o que veio da consulta anterior e não foi alterado à mão
    function limparPreenchidos(form) {
        form.querySelectorAll('[data-auto]').forEach(el => {
            if (el.value === el.dataset.auto) el.value = '';
            delete el.dataset.auto;
        });
    }

    function preencher(form, dados, substituir = false) {
        let cortou = false, mantidos = 0;
        for (const [nome, valor] of Object.entries(dados)) {
            const el = form.elements[nome];
            if (!el || !valor) continue;
            if (!substituir && el.value.trim() !== '') { mantidos++; continue; } // não sobrescreve o que já foi digitado
            const max = el.maxLength > 0 ? el.maxLength : 0;
            if (max && valor.length > max) cortou = true;
            el.value = max ? valor.slice(0, max).trim() : valor;
            el.dispatchEvent(new Event('input', { bubbles: true })); // aplica a máscara do telefone
            el.dataset.auto = el.value;
        }
        return { cortou, mantidos };
    }

    document.querySelectorAll(campoDoc).forEach(campo => {
        const status = document.createElement('small');
        status.className = 'cnpj-status';
        status.setAttribute('aria-live', 'polite');
        status.textContent = 'Digite um CNPJ para preencher os dados automaticamente.';
        campo.after(status);
        let ultimo = campo.value.toUpperCase().replace(/[^0-9A-Z]/g, ''), pedido = null;

        const avisar = (texto, tipo = '') => { status.textContent = texto; status.dataset.tipo = tipo; };

        campo.addEventListener('input', async () => {
            const cnpj = campo.value.toUpperCase().replace(/[^0-9A-Z]/g, '');
            if (cnpj === ultimo) return;
            ultimo = cnpj;
            pedido?.abort();
            limparPreenchidos(campo.form);
            if (cnpj.length !== 14) return avisar('Digite um CNPJ para preencher os dados automaticamente.');
            if (!cnpjValido(cnpj)) return avisar('CNPJ inválido. Confira os números.', 'erro');

            const atual = pedido = new AbortController();
            const limite = setTimeout(() => atual.abort('tempo'), 12000);
            avisar('Consultando a base da Receita Federal…', 'buscando');
            try {
                const r = await fetch(API + cnpj, { signal: atual.signal });
                if (r.status === 404) return avisar('CNPJ não encontrado na base. Preencha à mão.', 'erro');
                if (!r.ok) throw new Error(r.status);
                const d = await r.json();
                if (atual !== pedido || atual.signal.aborted) return;
                const dados = dadosDoCadastro(d);
                const { cortou, mantidos } = preencher(campo.form, dados);
                const situacao = d.descricao_situacao_cadastral || 'não informada';
                avisar(`Dados carregados · situação: ${situacao}${cortou ? ' · confira os textos que foram cortados' : ''}`,
                    situacao === 'ATIVA' ? 'ok' : 'erro');
                if (mantidos) { // já havia texto (ex.: editando um cadastro): a troca só acontece se a pessoa pedir
                    const troca = document.createElement('button');
                    troca.type = 'button';
                    troca.textContent = 'Substituir os campos pelos dados da Receita';
                    troca.style.cssText = 'display:block;margin:6px 0 0;padding:0;border:0;background:none;color:inherit;font:inherit;text-decoration:underline;cursor:pointer';
                    troca.addEventListener('click', ev => { ev.preventDefault(); preencher(campo.form, dados, true); troca.remove(); });
                    status.append(troca);
                }
            } catch (e) {
                if (atual !== pedido) return; // outro CNPJ foi digitado
                avisar('Consulta indisponível agora. Preencha à mão ou digite o CNPJ de novo.', 'erro');
                ultimo = '';
            } finally {
                clearTimeout(limite);
            }
        });
    });
})();
