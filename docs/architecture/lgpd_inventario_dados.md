# Inventário Inicial de Dados — LGPD

Este inventário é uma primeira matriz técnica. Ele deve ser refinado quando o SindG definir prazos de retenção, bases legais finais e eventuais políticas por tenant.

| Módulo | Dados tratados | Categoria | Risco | Controles esperados |
| --- | --- | --- | --- | --- |
| Usuários e RBAC | nome, e-mail, papel, status, sessão, permissões | pessoal / segurança | alto | senha com hash, RBAC, auditoria, logs mascarados |
| Tenants / Perfil do Sindicato | razão social, CNPJ, endereço, contatos, logo, e-mail de contribuições | pessoa jurídica / contato | médio | permissão administrativa, auditoria em edição |
| Contribuintes | razão social, CNPJ/CPF quando aplicável, endereço, contatos, capital social, CNAE, regime, porte, observações | cadastral / potencial pessoal | alto | tenant scope, auditoria, evitar dados sensíveis em campos livres |
| Escritórios | documento CPF/CNPJ, responsável técnico, CRC, contatos, endereço | cadastral / pessoal | alto | CRC opcional, auditoria, restrição por permissão |
| Cadastros Base | cidades, CNAEs, regimes, portes, bancos, contas, tipos de contribuição | operacional | médio | tenant scope, auditoria em escrita |
| Contas bancárias | agência, conta, convênio, carteira, chave Pix, sequenciais | financeiro / segredo parcial | alto | permissões restritas, mascaramento, não expor segredos |
| Credenciais bancárias | client id, client secret, certificados, tokens, webhook secrets | segredo técnico | crítico | criptografia, mascaramento, acesso SHZ restrito |
| Boletos | protocolo, nosso número, linha digitável, valores, vencimentos, pagamento, pagador | financeiro / potencial pessoal | alto | auditoria, RBAC, não expor payload bancário bruto |
| Bolepix | txid, copia-e-cola, QR, e2eid, status Pix | financeiro | alto | idempotência, logs mascarados, baixa auditada |
| Retorno / CNAB / API bancária | remessas, retornos, ocorrências, payloads normalizados | financeiro / diagnóstico | alto | `bank_api_logs` mascarado, armazenamento protegido |
| Extrato bancário | saldos, lançamentos, descrições, documentos de contraparte, tarifas, estornos | confidencial financeiro / terceiros | crítico | permissão específica, auditoria, documentos mascarados, retenção curta a definir |
| Conciliação | candidatos, vínculos, divergências, justificativas | financeiro / campo livre | alto | justificativa obrigatória, evitar dados sensíveis, auditoria |
| Relatórios | dados financeiros/cadastrais filtrados e exportados | extração em massa | alto | permissão de exportação, audit log, limite de linhas |
| Mala direta | destinatários, endereço, telefone, e-mail principal | comunicação / cadastral | alto | `direct_mail_enabled`, auditoria em export/impressão |
| Logs técnicos | erros, contexto, provider, operação, IP/eventos técnicos | segurança / diagnóstico | alto | `DataMasker`, rotação, retenção a definir |
| Audit logs | usuário, ação, entidade, antes/depois, impersonação | segurança / jurídico | alto | `DataMasker`, retenção jurídica, sem payload sensível desnecessário |

## Campos Livres que Exigem Orientação

- observações do contribuinte;
- motivo de cancelamento;
- justificativa de conciliação;
- mensagens de erro operacional;
- notas internas futuras;
- textos institucionais configuráveis.

Regra: campos livres não devem receber dados de saúde, religião, política, informações familiares, documentos de terceiros sem necessidade ou qualquer detalhe que não seja indispensável para a operação sindical.

## Prioridade de Revisão

1. Extrato bancário e conciliação.
2. Relatórios/exportações.
3. Logs técnicos e `bank_api_logs`.
4. Contribuintes e escritórios.
5. Mala direta e futuras campanhas digitais.
