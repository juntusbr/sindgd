(function () {
    let modalInstance = null;
    let formData = null;
    let currentOptions = {};
    let companyControl = null;
    let accountantControl = null;
    let confirming = false;
    let pendingPayload = null;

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

    function isGuiasMode() {
        return currentOptions.mode === 'guias';
    }

    function labels() {
        return isGuiasMode()
            ? {singular: 'guia', plural: 'guias', title: 'Gerar sindical', cctEmpty: 'Cadastre uma tabela CCT ativa para este tipo antes de gerar guias.'}
            : {singular: 'boleto', plural: 'boletos', title: 'Gerar patronal', cctEmpty: 'Cadastre uma tabela CCT ativa para este tipo antes de gerar boletos.'};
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
                                <h5 class="modal-title">Gerar patronal</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                            </div>
                            <div class="modal-body">
                                <div class="row g-3" id="batchFormFields">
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
                                        <div class="form-hint" id="batch_due_date_hint">Selecione tipo e exercício ou informe o vencimento.</div>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="batch_accountant_ids">Escritórios</label>
                                        <div class="d-flex flex-wrap gap-2 mb-2">
                                            <button type="button" class="btn btn-sm btn-outline-secondary" id="batchAccountantSelectAll">Marcar todos</button>
                                            <button type="button" class="btn btn-sm btn-outline-secondary" id="batchAccountantExceptOwnWriting">Todos exceto escrita própria</button>
                                            <button type="button" class="btn btn-sm btn-outline-secondary" id="batchAccountantClear">Limpar</button>
                                        </div>
                                        <select class="form-select" id="batch_accountant_ids" multiple></select>
                                        <div class="form-hint">Deixe vazio para incluir todos os escritórios. Selecione um ou mais para limitar a geração às carteiras escolhidas.</div>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="batch_city_ids">Cidades</label>
                                        <select class="form-select" id="batch_city_ids" multiple></select>
                                        <div class="form-hint">Deixe vazio para todas as cidades. São listadas apenas cidades com contribuintes em uso.</div>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="batch_company_ids">Contribuintes</label>
                                        <select class="form-select" id="batch_company_ids" multiple></select>
                                        <div class="form-hint" id="batch_company_hint">Deixe vazio para gerar para todos os contribuintes ativos vinculados ao tipo selecionado. Com escritórios selecionados, o lote fica limitado às carteiras marcadas.</div>
                                    </div>
                                </div>
                                <div id="batchConfirmContent" class="d-none"></div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn d-none" id="batchBackButton">Voltar</button>
                                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                                <button type="submit" class="btn btn-orange" id="saveBatchButton">Verificar</button>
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
                resetConfirmStep();
            });
        }

        const form = document.getElementById('batchForm');
        if (!form.dataset.sindgBoletoGeneratorBound) {
            form.dataset.sindgBoletoGeneratorBound = '1';
            form.addEventListener('submit', submit);
        }

        const backButton = document.getElementById('batchBackButton');
        if (backButton && !backButton.dataset.sindgBoletoGeneratorBound) {
            backButton.dataset.sindgBoletoGeneratorBound = '1';
            backButton.addEventListener('click', resetConfirmStep);
        }

        const typeSelect = document.getElementById('batch_contribution_type_id');
        if (typeSelect && !typeSelect.dataset.sindgBoletoGeneratorYearsBound) {
            typeSelect.dataset.sindgBoletoGeneratorYearsBound = '1';
            typeSelect.addEventListener('change', () => {
                batchDueDateUserEdited = false;
                refreshExerciseOptions();
            });
        }

        const yearSelect = document.getElementById('batch_exercise_year');
        if (yearSelect && !yearSelect.dataset.sindgBoletoGeneratorDueBound) {
            yearSelect.dataset.sindgBoletoGeneratorDueBound = '1';
            yearSelect.addEventListener('change', () => {
                batchDueDateUserEdited = false;
                refreshBatchDueDatePrefill(true);
            });
        }

        const dueDateInput = document.getElementById('batch_due_date');
        if (dueDateInput && !dueDateInput.dataset.sindgBoletoGeneratorDueBound) {
            dueDateInput.dataset.sindgBoletoGeneratorDueBound = '1';
            dueDateInput.addEventListener('input', () => {
                batchDueDateUserEdited = true;
            });
        }

        const accountantSelect = document.getElementById('batch_accountant_ids');
        if (accountantSelect && !accountantSelect.dataset.sindgBoletoGeneratorAccountantBound) {
            accountantSelect.dataset.sindgBoletoGeneratorAccountantBound = '1';
            accountantSelect.addEventListener('change', () => refreshCompanyOptions(Boolean(currentOptions.lockCompany && currentOptions.companyId)));
        }

        const citySelect = document.getElementById('batch_city_ids');
        if (citySelect && !citySelect.dataset.sindgBoletoGeneratorCityBound) {
            citySelect.dataset.sindgBoletoGeneratorCityBound = '1';
            citySelect.addEventListener('change', () => refreshCompanyOptions(Boolean(currentOptions.lockCompany && currentOptions.companyId)));
        }

        const bindBatchAccountantShortcut = (id, handler) => {
            const button = document.getElementById(id);
            if (button && !button.dataset.sindgBoletoGeneratorBound) {
                button.dataset.sindgBoletoGeneratorBound = '1';
                button.addEventListener('click', handler);
            }
        };
        bindBatchAccountantShortcut('batchAccountantSelectAll', () => {
            setBatchAccountantSelection((formData?.accountants || []).map((item) => Number(item.id || 0)).filter(Boolean));
        });
        bindBatchAccountantShortcut('batchAccountantExceptOwnWriting', () => {
            setBatchAccountantSelection(
                (formData?.accountants || [])
                    .filter((item) => !isOwnWritingAccountant(item))
                    .map((item) => Number(item.id || 0))
                    .filter(Boolean)
            );
        });
        bindBatchAccountantShortcut('batchAccountantClear', () => setBatchAccountantSelection([]));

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

    function cityLabel(item) {
        const name = item.name || '-';
        const uf = item.uf ? `/${item.uf}` : '';
        return `${name}${uf}`;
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

    function standardDueDateForContribution(typeId, exerciseYear) {
        const byType = (formData?.contribution_type_standard_due_dates || {})[String(typeId || '')] || {};
        return byType[String(exerciseYear || '')] || '';
    }

    let batchDueDateUserEdited = false;

    function refreshBatchDueDatePrefill(force = false) {
        const typeId = document.getElementById('batch_contribution_type_id')?.value || '';
        const year = document.getElementById('batch_exercise_year')?.value || '';
        const input = document.getElementById('batch_due_date');
        const hint = document.getElementById('batch_due_date_hint');
        if (!input) {
            return;
        }
        if (!force && batchDueDateUserEdited && input.value) {
            return;
        }
        const suggested = standardDueDateForContribution(typeId, year);
        if (suggested) {
            input.value = suggested;
            batchDueDateUserEdited = false;
            if (hint) {
                hint.textContent = 'Preenchido com o vencimento padrão da CCT; você pode alterar.';
            }
            return;
        }
        if (hint) {
            hint.textContent = typeId && year
                ? 'A CCT não tem vencimento padrão cadastrado; informe a data.'
                : 'Selecione tipo e exercício ou informe o vencimento.';
        }
    }

    function normalizeAccountantName(value) {
        return String(value || '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase();
    }

    function isOwnWritingAccountant(item) {
        return /escrita\s*propria/.test(normalizeAccountantName(item?.name));
    }

    function batchAccountantIdsSelected() {
        const select = document.getElementById('batch_accountant_ids');
        return select ? selectedValues(select) : [];
    }

    function batchCityIdsSelected() {
        const select = document.getElementById('batch_city_ids');
        return select ? selectedValues(select) : [];
    }

    function appendAccountantIdsToSearchParams(params, accountantIds) {
        (accountantIds || []).forEach((id) => params.append('accountant_ids[]', String(id)));
    }

    function appendCityIdsToSearchParams(params, cityIds) {
        (cityIds || []).forEach((id) => params.append('city_ids[]', String(id)));
    }

    function companiesForAccountants(accountantIds) {
        const ids = (accountantIds || []).map(Number).filter(Boolean);
        if (ids.length === 0) {
            return formData?.companies || [];
        }

        const allowed = new Set(ids);
        return (formData?.companies || []).filter((item) => allowed.has(Number(item.accountant_id || 0)));
    }

    function companiesForBatchSelection(accountantIds, cityIds) {
        let list = companiesForAccountants(accountantIds);
        const cities = (cityIds || []).map(Number).filter(Boolean);
        if (cities.length === 0) {
            return list;
        }
        const allowedCities = new Set(cities);
        return list.filter((item) => allowedCities.has(Number(item.city_id || 0)));
    }

    function setBatchAccountantSelection(accountantIds) {
        const select = document.getElementById('batch_accountant_ids');
        if (!select) {
            return;
        }

        const selected = new Set((accountantIds || []).map(String));
        Array.from(select.options).forEach((option) => {
            option.selected = selected.has(option.value);
        });
        window.SindGSearchableSelect?.refreshAll();
        refreshCompanyOptions(Boolean(currentOptions.lockCompany && currentOptions.companyId));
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
                : labels().cctEmpty;
        }

        if (button) {
            button.disabled = years.length === 0;
        }

        refreshBatchDueDatePrefill(true);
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
            if (!confirming) {
                button.textContent = disabled ? 'Verificando...' : 'Verificar';
            } else {
                button.textContent = disabled ? 'Gerando...' : 'Confirmar e Gerar';
            }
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
        const selected = lockCompany ? [currentOptions.companyId] : selectedValues(select);
        fillSelect(select, companiesForBatchSelection(batchAccountantIdsSelected(), batchCityIdsSelected()), companyLabel, selected);
        refreshCompanyControl(lockCompany);
    }

    function refreshBatchCityOptions() {
        const select = document.getElementById('batch_city_ids');
        if (!select) {
            return;
        }
        const selected = batchCityIdsSelected();
        fillSelect(select, formData?.generation_cities || [], cityLabel, selected, '');
        window.SindGSearchableSelect?.refreshAll();
    }

    function resetConfirmStep() {
        confirming = false;
        pendingPayload = null;
        document.getElementById('batchFormFields')?.classList.remove('d-none');
        const confirmDiv = document.getElementById('batchConfirmContent');
        if (confirmDiv) {
            confirmDiv.classList.add('d-none');
            confirmDiv.innerHTML = '';
        }
        document.getElementById('batchBackButton')?.classList.add('d-none');
        const saveBtn = document.getElementById('saveBatchButton');
        if (saveBtn) {
            saveBtn.disabled = false;
            saveBtn.textContent = 'Verificar';
        }
    }

    function showConfirmStep(count, isAllEligible, payload) {
        confirming = true;
        pendingPayload = payload;

        document.getElementById('batchFormFields')?.classList.add('d-none');
        document.getElementById('batchBackButton')?.classList.remove('d-none');

        const typeText = document.getElementById('batch_contribution_type_id')?.selectedOptions[0]?.text || '-';
        const label = labels();
        const dueDateText = payload.due_date
            ? new Date(payload.due_date + 'T12:00:00').toLocaleDateString('pt-BR')
            : '-';
        const cityIds = Array.isArray(payload.city_ids) ? payload.city_ids : [];
        const cityRow = cityIds.length > 0
            ? `<tr><th>Cidades</th><td>${escapeHtml(String(cityIds.length))} selecionada(s)</td></tr>`
            : '';

        const today = new Date().toISOString().slice(0, 10);
        const isPastDue = payload.due_date && payload.due_date < today;
        const scopeHints = [
            (payload.accountant_ids || []).length ? 'nas carteiras selecionadas' : '',
            cityIds.length ? 'nas cidades selecionadas' : '',
        ].filter(Boolean).join(' e ');
        const warnings = [
            isAllEligible ? `<strong>Nenhum contribuinte selecionado.</strong> A geração será feita para <strong>todos</strong> os ${escapeHtml(String(count))} contribuintes elegíveis${scopeHints ? ` ${scopeHints}` : ' do tipo selecionado'}.` : '',
            isPastDue ? `<strong>Vencimento anterior a hoje.</strong> A geração ficará com vencimento já passado.` : '',
        ].filter(Boolean).map((msg) => `<div class="form-hint text-warning mt-2">${msg}</div>`).join('');

        const confirmDiv = document.getElementById('batchConfirmContent');
        confirmDiv.innerHTML = `
            <p class="mb-2">Confirme os dados antes de gerar:</p>
            <table class="table table-sm table-bordered mb-0">
                <tbody>
                    <tr><th class="w-40">Tipo</th><td>${escapeHtml(typeText)}</td></tr>
                    <tr><th>Exercício</th><td>${escapeHtml(String(payload.exercise_year))}</td></tr>
                    <tr><th>Vencimento</th><td>${escapeHtml(dueDateText)}</td></tr>
                    ${cityRow}
                    <tr><th>${escapeHtml(label.plural.charAt(0).toUpperCase() + label.plural.slice(1))} a gerar</th><td><strong>${escapeHtml(String(count))}</strong></td></tr>
                </tbody>
            </table>${warnings}
        `;
        confirmDiv.classList.remove('d-none');

        const saveBtn = document.getElementById('saveBatchButton');
        if (saveBtn) {
            saveBtn.disabled = false;
            saveBtn.textContent = 'Confirmar e Gerar';
        }
    }

    function open(options) {
        currentOptions = options || {};
        currentOptions.mode = currentOptions.mode === 'guias' ? 'guias' : 'boletos';
        const lockCompany = Boolean(currentOptions.lockCompany && currentOptions.companyId);
        const modal = ensureModal();
        const form = document.getElementById('batchForm');
        form.reset();
        resetConfirmStep();
        batchDueDateUserEdited = false;
        const label = labels();
        const title = modal.querySelector('.modal-title');
        if (title) {
            title.textContent = label.title;
        }
        const hint = document.getElementById('batch_company_hint');
        if (hint) {
            hint.textContent = lockCompany
                ? `Geração individual de ${label.singular} para ${currentOptions.companyName || 'o contribuinte selecionado'}.`
                : 'Deixe vazio para gerar para todos os contribuintes ativos vinculados ao tipo selecionado.';
        }

        loadFormData()
            .then((data) => {
                const contributionTypes = (data.contribution_types || []).filter((type) => {
                    const sitcsEnabled = Number(type.caixa_sitcs_enabled || 0) === 1;
                    return isGuiasMode() ? sitcsEnabled : !sitcsEnabled;
                });
                if (contributionTypes.length === 0) {
                    throw new Error(isGuiasMode()
                        ? 'Nenhum tipo SITCS habilitado para gerar guias.'
                        : 'Nenhum tipo habilitado para gerar boletos.');
                }
                fillSelect(document.getElementById('batch_contribution_type_id'), contributionTypes, (item) => `${typeLabel(item)} / ${accountLabel(item)}`);
                fillSelect(document.getElementById('batch_accountant_ids'), data.accountants || [], accountantLabel);
                refreshBatchCityOptions();
                refreshExerciseOptions();
                refreshCompanyOptions(lockCompany);
                if (window.SindGSearchableSelect) {
                    accountantControl = window.SindGSearchableSelect.enhance(document.getElementById('batch_accountant_ids'), {
                        placeholder: 'Buscar e marcar escritórios',
                        emptyText: 'Escritório não encontrado.',
                        multiple: true,
                    });
                    window.SindGSearchableSelect.enhance(document.getElementById('batch_city_ids'), {
                        placeholder: 'Buscar e marcar cidades',
                        emptyText: 'Cidade não encontrada.',
                        multiple: true,
                    });
                }
                modalInstance.show();
            })
            .catch((error) => showToast(error.message || `Não foi possível abrir a geração de ${label.plural}.`));
    }

    function selectedContributionType() {
        const typeId = Number(document.getElementById('batch_contribution_type_id')?.value || 0);
        return (formData?.contribution_types || []).find((type) => Number(type.id || 0) === typeId) || null;
    }

    function generatedIds(result) {
        return (result?.data?.generated || [])
            .map((item) => Number(item.id || 0))
            .filter(Boolean);
    }

    function openDownload(id) {
        if (!id) {
            return;
        }

        const anchor = document.createElement('a');
        anchor.href = `/api/boletos/remittances/download/?id=${encodeURIComponent(id)}`;
        anchor.target = '_blank';
        anchor.rel = 'noopener';
        document.body.appendChild(anchor);
        anchor.click();
        anchor.remove();
    }

    function generateRemittanceAfterGuides(result) {
        const ids = generatedIds(result);
        const type = selectedContributionType();
        const bankAccountId = Number(type?.bank_account_id || 0);

        if (ids.length === 0 || bankAccountId <= 0) {
            showToast('Guias criadas, mas não foi possível identificar os dados para gerar a remessa.');
            modalInstance.hide();
            currentOptions.onSuccess?.(result);
            return Promise.resolve();
        }

        return fetch('/api/boletos/remittances/generate/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({bank_account_id: bankAccountId, boleto_ids: ids, ack_sitcs_exclusions: true}),
        })
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(`Guias criadas, mas a remessa não foi gerada: ${payload.message || 'verifique os dados da conta.'}`);
                    modalInstance.hide();
                    currentOptions.onSuccess?.(result);
                    return;
                }

                const remittance = payload.data || {};
                const filename = remittance.filename ? ` ${remittance.filename}` : '';
                showToast(`Guias criadas e remessa${filename} disponível para download.`);
                currentOptions.onSuccess?.(result, payload);
                modalInstance.hide();
                openDownload(remittance.id);
            })
            .catch(() => {
                showToast('Guias criadas, mas não foi possível gerar a remessa.');
                modalInstance.hide();
                currentOptions.onSuccess?.(result);
            });
    }

    function showSitcsExclusions(invalidCompanies, message, validCount) {
        confirming = true;
        pendingPayload = {...(pendingPayload || {}), ack_sitcs_exclusions: true};
        document.getElementById('batchFormFields')?.classList.add('d-none');
        document.getElementById('batchBackButton')?.classList.remove('d-none');
        const rows = invalidCompanies.slice(0, 30).map((company) => {
            const issues = (company.issues || []).map((issue) => issue.label || issue.code).join('; ');
            return `<tr>
                <td>${escapeHtml(company.razao_social || '-')}<div class="text-muted small">${escapeHtml(company.cnpj || '-')}</div></td>
                <td>${escapeHtml(issues || '-')}</td>
            </tr>`;
        }).join('');
        const confirmDiv = document.getElementById('batchConfirmContent');
        confirmDiv.innerHTML = `
            <div class="alert alert-warning">
                <div class="fw-semibold">${escapeHtml(message || 'Alguns contribuintes ficarão fora da geração SITCS.')}</div>
                <div>${escapeHtml(String(validCount || 0))} guia(s) válida(s) podem ser geradas agora.</div>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-0">
                    <thead><tr><th>Contribuinte</th><th>Motivo</th></tr></thead>
                    <tbody>${rows}</tbody>
                </table>
            </div>
            <div class="form-hint mt-2">Depois de corrigidos, os contribuintes excluídos poderão entrar em uma geração futura.</div>`;
        confirmDiv.classList.remove('d-none');
        const button = document.getElementById('saveBatchButton');
        if (button) {
            button.disabled = Number(validCount || 0) <= 0;
            button.textContent = 'Gerar apenas válidos';
        }
    }

    function showSkippedCompanies(skipped, message) {
        confirming = false;
        pendingPayload = null;
        document.getElementById('batchFormFields')?.classList.add('d-none');
        document.getElementById('batchBackButton')?.classList.remove('d-none');
        const rows = skipped.slice(0, 40).map((item) => {
            const name = item.razao_social || `Contribuinte #${item.company_id || '?'}`;
            return `<tr>
                <td>${escapeHtml(name)}<div class="text-muted small">${escapeHtml(item.cnpj || '-')}</div></td>
                <td>${escapeHtml(item.reason || '-')}</td>
            </tr>`;
        }).join('');
        const confirmDiv = document.getElementById('batchConfirmContent');
        confirmDiv.innerHTML = `
            <div class="alert alert-warning">
                <div class="fw-semibold">${escapeHtml(message || 'Nenhum boleto foi gerado.')}</div>
                <div class="small mt-1">Resposta da API (não é CSRF). Nenhum título novo foi criado — veja os motivos abaixo.</div>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-0">
                    <thead><tr><th>Contribuinte</th><th>Motivo</th></tr></thead>
                    <tbody>${rows}</tbody>
                </table>
            </div>`;
        confirmDiv.classList.remove('d-none');
        const button = document.getElementById('saveBatchButton');
        if (button) {
            button.disabled = false;
            button.textContent = 'Voltar e ajustar';
        }
    }

    function ensureProgressModal() {
        let modal = document.getElementById('apiGenerationProgressModal');
        if (!modal) {
            document.body.insertAdjacentHTML('beforeend', `
                <div class="modal modal-blur fade" id="apiGenerationProgressModal" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title">Registro bancário em andamento</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                            </div>
                            <div class="modal-body">
                                <div class="d-flex justify-content-between mb-2">
                                    <div class="fw-semibold" id="apiGenerationProgressTitle">0 / 0 registrados</div>
                                    <div class="text-muted small" id="apiGenerationProgressStatus">Processando...</div>
                                </div>
                                <div class="progress mb-3"><div class="progress-bar bg-orange" id="apiGenerationProgressBar" style="width:0%"></div></div>
                                <div class="text-muted small" id="apiGenerationProgressDetails">Pendentes: 0 · Erros: 0</div>
                            </div>
                            <div class="modal-footer"><button type="button" class="btn" data-bs-dismiss="modal">Fechar</button></div>
                        </div>
                    </div>
                </div>
            `);
            modal = document.getElementById('apiGenerationProgressModal');
        }
        return modal;
    }

    function renderProgress(job) {
        const total = Number(job?.total || 0);
        const registered = Number(job?.registered || 0);
        const errors = Number(job?.errors || 0);
        const pending = Number(job?.pending || 0) + Number(job?.processing || 0);
        const done = registered + errors;
        const pct = total > 0 ? Math.min(100, Math.round((done / total) * 100)) : 0;
        document.getElementById('apiGenerationProgressTitle').textContent = `${registered} / ${total} registrados`;
        document.getElementById('apiGenerationProgressStatus').textContent = job?.status === 'completed' ? 'Concluído' : 'Processando em segundo plano';
        document.getElementById('apiGenerationProgressBar').style.width = `${pct}%`;
        document.getElementById('apiGenerationProgressDetails').textContent = `Pendentes: ${pending} · Erros: ${errors}`;
    }

    function isJobComplete(job) {
        if (['completed', 'failed', 'cancelled'].includes(String(job?.status || ''))) {
            return true;
        }
        const total = Number(job?.total || 0);
        if (total <= 0) {
            return false;
        }
        const pending = Number(job?.pending || 0) + Number(job?.processing || 0);
        const done = Number(job?.registered || 0) + Number(job?.errors || 0);
        return pending === 0 && done >= total;
    }

    function pollJob(jobId) {
        if (!jobId) return;
        fetch('/api/boletos/generation-jobs/process/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({id: jobId, limit: 25}),
        })
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message || 'Não foi possível consultar o progresso.');
                    return;
                }
                const job = payload.data || {};
                renderProgress(job);
                if (isJobComplete(job)) {
                    if (job.status !== 'completed') {
                        job.status = 'completed';
                        renderProgress(job);
                    }
                    showToast(`Processamento concluído: ${Number(job.registered || 0)} registrado(s), ${Number(job.errors || 0)} com erro.`);
                    currentOptions.onSuccess?.({success: true, data: {job}});
                    return;
                }
                setTimeout(() => pollJob(jobId), 1500);
            })
            .catch(() => setTimeout(() => pollJob(jobId), 3000));
    }

    function doGenerate(payload) {
        setSubmitDisabled(true);
        fetch('/api/boletos/generate/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload),
        })
            .then((response) => response.json())
            .then((result) => {
                if (result.success) {
                    if (isGuiasMode() && currentOptions.autoRemittance) {
                        return generateRemittanceAfterGuides(result).finally(() => setSubmitDisabled(false));
                    }

                    setSubmitDisabled(false);
                    const data = result.data || {};
                    if (data.api_async && data.job_id) {
                        showToast(result.message || 'Registro bancário iniciado em segundo plano.');
                        const progressModal = ensureProgressModal();
                        renderProgress(data.job || {id: data.job_id, total: data.api_attempted || 0});
                        bootstrap.Modal.getOrCreateInstance(progressModal).show();
                        modalInstance.hide();
                        pollJob(data.job_id);
                        currentOptions.onSuccess?.(result);
                        return;
                    }
                    const apiErrors = data.api_errors || [];
                    const attempted = Number(data.api_attempted || 0);
                    const registered = Number(data.api_registered || 0);
                    let message = result.message || `${labels().plural.charAt(0).toUpperCase() + labels().plural.slice(1)} gerados com sucesso.`;
                    if (attempted > 0 && apiErrors.length > 0) {
                        const firstBankError = apiErrors.find((item) => item.bank_error)?.bank_error;
                        message += ` ${registered}/${attempted} registrado(s) via API bancária.`;
                        message += firstBankError?.action_hint || ' Verifique os Logs de Integração para detalhes.';
                    } else if (attempted > 0 && registered === attempted) {
                        message += ` ${registered}/${attempted} registrado(s) via API bancária.`;
                    }
                    showToast(message);
                    modalInstance.hide();
                    currentOptions.onSuccess?.(result);
                    return;
                }

                setSubmitDisabled(false);
                const data = result.data || {};
                const invalidCompanies = Array.isArray(data.invalid_companies) ? data.invalid_companies : [];
                const skipped = Array.isArray(data.skipped) ? data.skipped : [];
                if (data.requires_confirmation && invalidCompanies.length > 0) {
                    showToast(result.message || 'Alguns contribuintes ficarão fora da geração.');
                    showSitcsExclusions(invalidCompanies, result.message || '', Number(data.valid_count || 0));
                    return;
                }
                if (skipped.length > 0) {
                    showSkippedCompanies(skipped, result.message || `Nenhum ${labels().singular} foi gerado.`);
                    showToast(result.message || `Nenhum ${labels().singular} foi gerado — veja os motivos.`);
                    return;
                }
                showToast(bankErrorMessage(result, `Não foi possível gerar ${labels().plural}.`));
                resetConfirmStep();
            })
            .catch(() => {
                setSubmitDisabled(false);
                showToast(`Não foi possível gerar ${labels().plural}.`);
                resetConfirmStep();
            });
    }

    function submit(event) {
        event.preventDefault();

        // Phase 2: confirmed — generate
        if (confirming && pendingPayload) {
            doGenerate(pendingPayload);
            return;
        }

        // Phase 1: gather payload and show confirmation
        const select = document.getElementById('batch_company_ids');
        const lockCompany = Boolean(currentOptions.lockCompany && currentOptions.companyId);
        const payload = {
            contribution_type_id: Number(document.getElementById('batch_contribution_type_id').value),
            exercise_year: Number(document.getElementById('batch_exercise_year').value),
            due_date: document.getElementById('batch_due_date').value,
            accountant_ids: batchAccountantIdsSelected(),
            city_ids: batchCityIdsSelected(),
            company_ids: lockCompany ? [Number(currentOptions.companyId)] : selectedValues(select),
            registration_mode: isGuiasMode() ? 'cnab' : 'api',
        };

        // If specific companies are locked or explicitly selected, we know the exact count
        if (lockCompany) {
            showConfirmStep(1, false, payload);
            return;
        }

        if (payload.company_ids.length > 0) {
            showConfirmStep(payload.company_ids.length, false, payload);
            return;
        }

        // No specific companies selected — fetch count from diagnostics
        setSubmitDisabled(true);
        const diagParams = new URLSearchParams({
            contribution_type_id: String(payload.contribution_type_id),
            exercise_year: String(payload.exercise_year),
            due_date: String(payload.due_date || ''),
        });
        appendAccountantIdsToSearchParams(diagParams, payload.accountant_ids);
        appendCityIdsToSearchParams(diagParams, payload.city_ids);

        fetch(`/api/boletos/generation-diagnostics/?${diagParams.toString()}`)
            .then((r) => r.json())
            .then((result) => {
                setSubmitDisabled(false);
                const count = result.data?.summary?.missing ?? '?';
                showConfirmStep(count, true, payload);
            })
            .catch(() => {
                setSubmitDisabled(false);
                showToast(`Não foi possível calcular o total de ${labels().plural}.`);
            });
    }

    window.SindGBoletoGenerator = {
        open,
        resetCache: () => { formData = null; },
    };
}());
