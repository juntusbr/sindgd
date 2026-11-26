<?php

declare(strict_types=1);

namespace App\Core;

use OpenApi\Attributes as OA;

#[OA\Info(
    version: '2.0.0',
    title: 'SindG API v2.0',
    description: 'Motor de arrecadação sindical SaaS — SHZ Sistemas. '
        . 'Todos os endpoints exigem sessão autenticada (cookie PHPSESSID), '
        . 'exceto webhooks bancários e a segunda via pública de boletos. '
        . 'Respostas seguem o envelope `{success, data, message}`.',
    contact: new OA\Contact(name: 'SHZ Sistemas', email: 'suporte@shz.com.br')
)]
#[OA\Server(url: '/', description: 'SindG')]
#[OA\SecurityScheme(
    securityScheme: 'session',
    type: 'apiKey',
    in: 'cookie',
    name: 'PHPSESSID',
    description: 'Sessão PHP autenticada. Faça login em /auth/login/ antes de usar os endpoints.'
)]
#[OA\SecurityScheme(
    securityScheme: 'certificateBearerToken',
    type: 'http',
    scheme: 'bearer',
    description: 'Token técnico do sistema externo de certificados. Gerado, rotacionado e revogado pela SHZ Master '
        . 'por sindicato (tabela tenant_integration_tokens). Envie Authorization: Bearer {token}. Sujeito a rate limit por token.'
)]
#[OA\Tag(name: 'Autenticação', description: 'Login e logout')]
#[OA\Tag(name: 'Usuários', description: 'Gestão de usuários do tenant e da plataforma')]
#[OA\Tag(name: 'Contribuintes', description: 'Cadastro de empresas/contribuintes do sindicato')]
#[OA\Tag(name: 'Boletos', description: 'Emissão, pagamento, remessa, retorno e e-mail de boletos')]
#[OA\Tag(name: 'Arrecadação', description: 'Resumos, extrato bancário e conciliação automática')]
#[OA\Tag(name: 'Master Data', description: 'Tabelas base: cidades, CNAEs, regimes e portes')]
#[OA\Tag(name: 'Infraestrutura Bancária', description: 'Bancos, agências e contas bancárias')]
#[OA\Tag(name: 'Tipos de Contribuição', description: 'Tipos e faixas de contribuição sindical (CCT)')]
#[OA\Tag(name: 'Configurações Bancárias', description: 'Credenciais de integração bancária (API/CNAB)')]
#[OA\Tag(name: 'Configurações do Tenant', description: 'Perfil institucional, SMTP, e-mail e template de boleto do sindicato')]
#[OA\Tag(name: 'Auditoria', description: 'Eventos auditaveis do tenant')]
#[OA\Tag(name: 'Escritórios', description: 'Escritórios de contabilidade e vínculo com contribuintes')]
#[OA\Tag(name: 'Relatórios', description: 'Relatórios financeiros e cadastrais exportáveis')]
#[OA\Tag(name: 'REPIS', description: 'Validação de REPIS — Programa de Regularização de Contribuições Sociais')]
#[OA\Tag(name: 'Mala Direta', description: 'Campanhas de e-mail e gerenciamento de destinatários')]
#[OA\Tag(name: 'Dashboard', description: 'Indicadores e cartões de resumo do tenant')]
#[OA\Tag(name: 'Feriados', description: 'Calendário de feriados nacionais e locais')]
#[OA\Tag(name: 'Importação CSV', description: 'Importação em lote de contribuintes e dados cadastrais')]
#[OA\Tag(name: 'Webhooks', description: 'Receptores de eventos bancários (BB, Sicoob)')]
#[OA\Tag(name: 'Admin SHZ', description: 'Administração da plataforma — requer papel super_admin')]
#[OA\Tag(name: 'Integração Certificados', description: 'API técnica Bearer para o sistema externo de certificados — elegibilidade REPIS e sincronização incremental de contribuintes e escritórios')]
class OpenApiSpec {}
