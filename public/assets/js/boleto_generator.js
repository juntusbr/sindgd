(function () {
    let modalInstance = null;
    let formData = null;
    let currentOptions = {};
    let companyControl = null;
    let accountantControl = null;

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (char) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;',
        }[char]));
    }

    function selectedValues(select) {
        return Array.from(select.selectedOptions).map((option) => Number(option.value)).filter(Boolean);
    }

    function showToast(message) {
        if (typeof window.showToast === 'function') {
            window.showToast(message);
        }
    }

    function bankErrorMessage(payload, fallback) {
        const error = payload?.data?.bank_error || payload?.bank_error || null;
        if (!error) {
            return payload?.message || fallback;
        }

        const chunks = [payload?.message || fallback];
        if (error.bank_code) {
            chunks.push(`Código: ${error.bank_code}.`);
        }
        if (error.action_hint) {
            chunks.push(error.action_hint);
        }
        return chunks.join(' ');
    }

    function ensureStyles() {
        if (document.getElementById('sindgBoletoGeneratorStyles')) {
            return;
        }

        const style = document.createElement('style');
        style.id = 'sindgBoletoGeneratorStyles';
        style.textContent = `
            .sindg-boleto-generator-stacked{z-index:1090}
            .sindg-boleto-generator-backdrop{z-index:1085}
        `;
        document.head.appendChild(style);
    }

    function ensureModal() {
        ensureStyles();

        let modal = document.getElementById('batchModal');
        if (!modal) {
            document.body.insertAdjacentHTML('beforeend', `
                <div class="modal modal-blur fade" id="batchModal" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
                        <form class="modal-content" id="batchForm">
                            <div class="modal-header">
                                <h5 class="modal-title">Gerar boletos</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                            </div>
                            <div class="modal-body">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label" for="batch_contribution_type_id">Tipo de contribuição</label>
                                        <select class="form-select" id="batch_contribution_type_id" required></select>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label" for="batch_exercise_year">Exercício</label>
                                        <select class="form-select" id="batch_exercise_year" required></select>
                                        <div class="form-hint" id="batch_exercise_hint">Selecione um tipo para listar exercícios com CCT ativa.</div>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label" for="batch_due_date">Vencimento</label>
                                        <input class="form-control" id="batch_due_date" type="date" required>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="batch_accountant_id">Escritório</label>
                                        <select class="form-select" id="batch_accountant_id"></select>
                                        <div class="form-hint">Ao selecionar um escritório, a geração fica limitada aos contribuintes da carteira dele.</div>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="batch_company_ids">Contribuintes</label>
                                        <select class="form-select" id="batch_company_ids" multiple></select>
                                        <div class="form-hint" id="batch_company_hint">Deixe vazio para gerar para todos os contribuintes ativos vinculados ao tipo selecionado. Se um escritório for selecionado, o lote será limitado à carteira dele.</div>
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                                <button type="submit" class="btn btn-orange" id="saveBatchButton">Gerar</button>
                            </div>
                        </form>
                    </div>
                </div>
            `);
            modal = document.getElementById('batchModal');
        }

        if (!modal.dataset.sindgBoletoGeneratorZindexBound) {
            modal.dataset.sindgBoletoGeneratorZindexBound = '1';
            modal.addEventListener('shown.bs.modal', () => {
                if (document.querySelectorAll('.modal.show').length > 1) {
                    modal.classList.add('sindg-boleto-generator-stacked');
                    const backdrops = document.querySelectorAll('.modal-backdrop');
                    backdrops[backdrops.length - 1]?.classList.add('sindg-boleto-generator-backdrop');
                }
            });

            modal.addEventListener('hidden.bs.modal', () => {
                modal.classList.remove('sindg-boleto-generator-stacked');
                if (document.querySelectorAll('.modal.show').length > 0) {
                    document.body.classList.add('modal-open');
                }
                currentOptions = {};
            });
        }

        const form = document.getElementById('batchForm');
        if (!form.dataset.sindgBoletoGeneratorBound) {
            form.dataset.sindgBoletoGeneratorBound = '1';
            form.addEventListener('submit', submit);
        }

        const typeSelect = document.getElementById('batch_contribution_type_id');
        if (typeSelect && !typeSelect.dataset.sindgBoletoGeneratorYearsBound) {
            typeSelect.dataset.sindgBoletoGeneratorYearsBound = '1';
            typeSelect.addEventListener('change', refreshExerciseOptions);
        }

        const accountantSelect = document.getElementById('batch_accountant_id');
        if (accountantSelect && !accountantSelect.dataset.sindgBoletoGeneratorAccountantBound) {
            accountantSelect.dataset.sindgBoletoGeneratorAccountantBound = '1';
            accountantSelect.addEventListener('change', () => refreshCompanyOptions(Boolean(currentOptions.lockCompany && currentOptions.companyId)));
        }

        modalInstance = bootstrap.Modal.getOrCreateInstance(modal);
        return modal;
    }

    function typeLabel(item) {
        const periodicity = item.periodicity ? ` (${item.periodicity})` : '';
        return `${item.description || '-'}${periodicity}`;
    }

    function accountLabel(item) {
        const parts = [];
        if (item.bank_name) parts.push(item.bank_name);
        if (item.branch_code) parts.push(`Ag. ${item.branch_code}`);
        if (item.account_number) parts.push(`Cc. ${item.account_number}${item.account_digit ? '-' + item.account_digit : ''}`);
        return parts.join(' / ') || 'Conta não informada';
    }

    function companyLabel(item) {
        const doc = item.cnpj ? ` — ${item.cnpj}` : '';
        return `${item.razao_social || item.name || '-'}${doc}`;
    }

    function accountantLabel(item) {
        const doc = item.document || item.cnpj || '';
        return `${item.name || '-'}${doc ? ` — ${doc}` : ''}`;
    }

    function fillSelect(select, rows, labelFactory, selectedValuesList) {
        const selected = (selectedValuesList || []).map(String);
        select.innerHTML = rows.map((row) => {
            const value = String(row.id);
            return `<option value="${escapeHtml(value)}"${selected.includes(value) ? ' selected' : ''}>${escapeHtml(labelFactory(row))}</option>`;
        }).join('');
    }

    function fillSelectWithPlaceholder(select, rows, labelFactory, placeholder, selectedValuesList) {
        const selected = (selectedValuesList || []).map(String);
        select.innerHTML = `<option value="">${escapeHtml(placeholder)}</option>` + rows.map((row) => {
            const value = String(row.id);
            return `<option value="${escapeHtml(value)}"${selected.includes(value) ? ' selected' : ''}>${escapeHtml(labelFactory(row))}</option>`;
        }).join('');
    }

    function yearsForType(typeId) {
        return (formData?.contribution_type_years || {})[String(typeId || '')] || [];
    }

    function companiesForAccountant(accountantId) {
        const id = Number(accountantId || 0);
        if (id <= 0) {
            return formData?.companies || [];
        }

        return (formData?.companies || []).filter((item) => Number(item.accountant_id || 0) === id);
    }

    function refreshExerciseOptions() {
        const typeId = document.getElementById('batch_contribution_type_id')?.value || '';
        const years = yearsForType(typeId);
        const select = document.getElementById('batch_exercise_year');
        const hint = document.getElementById('batch_exercise_hint');
        const button = document.getElementById('saveBatchButton');

        if (!select) {
            return;
        }

        select.innerHTML = years.map((year) => `<option value="${escapeHtml(year)}">${escapeHtml(year)}</option>`).join('');
        select.disabled = years.length === 0;

        if (hint) {
            hint.textContent = years.length > 0
                ? 'Exercícios com CCT ativa para o tipo selecionado.'
                : 'Cadastre uma tabela CCT ativa para este tipo antes de gerar boletos.';
        }

        if (button) {
            button.disabled = years.length === 0;
        }
    }

    function loadFormData() {
        if (formData) {
            return Promise.resolve(formData);
        }

        return fetch('/api/boletos/form-data/')
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    throw new Error(payload.message || 'Não foi possível carregar dados para geração.');
                }
                formData = payload.data || {};
                return formData;
            });
    }

    function setSubmitDisabled(disabled) {
        const button = document.getElementById('saveBatchButton');
        if (button) {
            button.disabled = Boolean(disabled);
            button.textContent = disabled ? 'Gerando...' : 'Gerar';
        }
    }

    function refreshCompanyControl(lockCompany) {
        const select = document.getElementById('batch_company_ids');
        if (window.SindGSearchableSelect) {
            companyControl = window.SindGSearchableSelect.enhance(select, {
                placeholder: lockCompany ? 'Contribuinte fixado' : 'Buscar e adicionar contribuintes',
                emptyText: 'Contribuinte não encontrado.',
                multiple: true,
            });
            companyControl?.setDisabled(Boolean(lockCompany));
        }
        select.disabled = Boolean(lockCompany);
    }

    function refreshCompanyOptions(lockCompany) {
        const select = document.getElementById('batch_company_ids');
        const accountantId = document.getElementById('batch_accountant_id')?.value || '';
        const selected = lockCompany ? [currentOptions.companyId] : selectedValues(select);
        fillSelect(select, companiesForAccountant(accountantId), companyLabel, selected);
        refreshCompanyControl(lockCompany);
    }

    function open(options) {
        currentOptions = options || {};
        const lockCompany = Boolean(currentOptions.lockCompany && currentOptions.companyId);
        const modal = ensureModal();
        const form = document.getElementById('batchForm');
        form.reset();
        document.getElementById('batch_due_date').value = '';
        const hint = document.getElementById('batch_company_hint');
        if (hint) {
            hint.textContent = lockCompany
                ? `Geração individual para ${currentOptions.companyName || 'o contribuinte selecionado'}.`
                : 'Deixe vazio para gerar para todos os contribuintes ativos vinculados ao tipo selecionado.';
        }

        loadFormData()
            .then((data) => {
                fillSelect(document.getElementById('batch_contribution_type_id'), data.contribution_types || [], (item) => `${typeLabel(item)} / ${accountLabel(item)}`);
                fillSelectWithPlaceholder(document.getElementById('batch_accountant_id'), data.accountants || [], accountantLabel, 'Todos os escritórios');
                refreshExerciseOptions();
                refreshCompanyOptions(lockCompany);
                if (window.SindGSearchableSelect) {
                    accountantControl = window.SindGSearchableSelect.enhance(document.getElementById('batch_accountant_id'), {
                        placeholder: 'Buscar escritório',
                        emptyText: 'Escritório não encontrado.',
                        allowClear: true,
                    });
                }
                modalInstance.show();
            })
            .catch((error) => showToast(error.message || 'Não foi possível abrir a geração de boletos.'));
    }

    function submit(event) {
        event.preventDefault();

        const select = document.getElementById('batch_company_ids');
        const lockCompany = Boolean(currentOptions.lockCompany && currentOptions.companyId);
        const payload = {
            contribution_type_id: Number(document.getElementById('batch_contribution_type_id').value),
            exercise_year: Number(document.getElementById('batch_exercise_year').value),
            due_date: document.getElementById('batch_due_date').value,
            accountant_id: Number(document.getElementById('batch_accountant_id')?.value || 0),
            company_ids: lockCompany ? [Number(currentOptions.companyId)] : selectedValues(select),
        };

        setSubmitDisabled(true);
        fetch('/api/boletos/generate/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload),
        })
            .then((response) => response.json())
            .then((payload) => {
                setSubmitDisabled(false);
                if (payload.success) {
                    const data = payload.data || {};
                    const apiErrors = data.api_errors || [];
                    const attempted = Number(data.api_attempted || 0);
                    const registered = Number(data.api_registered || 0);
                    let message = payload.message || 'Boletos gerados com sucesso.';
                    if (attempted > 0 && apiErrors.length > 0) {
                        const firstBankError = apiErrors.find((item) => item.bank_error)?.bank_error;
                        message += ` ${registered}/${attempted} registrado(s) via API bancária.`;
                        message += firstBankError?.action_hint || ' Verifique os Logs de Integração para detalhes.';
                    } else if (attempted > 0 && registered === attempted) {
                        message += ` ${registered}/${attempted} registrado(s) via API bancária.`;
                    }
                    showToast(message);
                    modalInstance.hide();
                    currentOptions.onSuccess?.(payload);
                    return;
                }

                showToast(bankErrorMessage(payload, 'Não foi possível gerar boletos.'));
            })
            .catch(() => {
                setSubmitDisabled(false);
                showToast('Não foi possível gerar boletos.');
            });
    }

    window.SindGBoletoGenerator = {
        open,
        resetCache: () => { formData = null; },
    };
}());
