-- Conta "sistema" para atribuir eventos de auditoria gerados por chamadas
-- automatizadas (sem sessão humana), como as consultas que o sistema de
-- Certificados faz à API de integração. audit_logs.user_id é NOT NULL —
-- não existe hoje um "ator sistema" sem dono real; toda automação de fato
-- fica de fora da trilha de auditoria voltada ao tenant.
--
-- role = 'super_admin' + tenant_id = NULL: não é escolha por privilégio,
-- é a ÚNICA combinação que passa em chk_users_identity_tenant_scope
-- (migration 009) para uma conta sem tenant dono — tentado primeiro com
-- 'operador_sindicato' (o papel menos privilegiado do ENUM) e o próprio
-- banco rejeitou (constraint exige tenant_id NOT NULL para qualquer role
-- que não seja super_admin). O papel em si não importa na prática: esta
-- conta está bloqueada para login por DUAS vias independentes, então seu
-- role nunca chega a ser avaliado por nenhuma checagem de permissão:
--   1) status = 0            -> LoginAuthenticationService::isEligible()
--                                rejeita antes mesmo de comparar senha
--                                (verificado no código: como isEligible()
--                                já é false, o hash comparado é sempre
--                                DUMMY_PASSWORD_HASH — o valor real desta
--                                coluna password nunca chega a ser usado).
--                                PasswordRecoveryRequestService também
--                                exige status = 1 para sequer emitir um
--                                código de recuperação — recuperação de
--                                senha não é um caminho de acesso viável.
--   2) credential_activated_at = NULL -> segundo motivo independente de
--                                reprovação em isEligible(), mesmo padrão
--                                já usado para convites reais ainda não
--                                aceitos (ver migration 127).
-- Modo de suporte (impersonation) também não se aplica: troca o TENANT
-- visualizado por um super_admin já autenticado, nunca "assume" a sessão
-- de outro usuário (ver ImpersonationService) — não é um caminho para
-- "virar" esta conta.
-- Senha: hash bcrypt de um valor aleatório descartado imediatamente após
-- gerar o hash (ninguém o conhece) — irrelevante na prática pelo motivo
-- (1) acima, mantido só por padrão de não deixar coluna NOT NULL fraca.
INSERT IGNORE INTO users
    (tenant_id, name, email, password, role, status, credential_version, credential_activated_at)
VALUES
    (NULL, 'Integração SindG (sistema)', 'integracao-sistema@sindg.internal',
     '$2y$12$VbbupCBxUsofI.bdGxu6huWAreuXRsniMzY2m2Ralvf07pDtFbO/K',
     'super_admin', 0, 1, NULL);
