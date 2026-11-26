# Consulta fiscal avançada: IE e NIRE

## Contexto
O wizard de Contribuintes usa BrasilAPI como apoio para preencher dados cadastrais por CNPJ. Essa consulta não fornece IE e NIRE de forma confiável para o domínio do SindG.

## Problema atual
- IE pertence à esfera estadual/SEFAZ/SINTEGRA e costuma exigir consulta específica por CNPJ + UF.
- NIRE pertence à Junta Comercial e não faz parte do retorno padrão de APIs públicas simples de CNPJ.
- Automatizar esses campos com fonte incompleta pode gerar falsa confiança operacional.

## Proposta de evolução
- Manter IE e NIRE como campos manuais na fase atual.
- Avaliar integração futura com serviço especializado para IE, como SINTEGRA/SEFAZ via provedor homologado.
- Avaliar fonte específica para NIRE somente se houver demanda operacional clara do sindicato.

## Investigação 2026-06-24 — APIs oficiais da JUCESP (Integrador SP)
Pesquisa na web identificou que a JUCESP expõe APIs no canal "Integrador SP" (`integrador.sp.gov.br`, catálogo também espelhado em `api.prodesp.sp.gov.br`), categoria "APIs para Governo":

- **`jucesp-emp-nire`**: consulta individual de empresa por NIRE — traz dados do **registro comercial** (atos de constituição/alteração registrados na Junta, situação do registro na própria Junta), diferente do dado **fiscal** que o CNPJ/BrasilAPI já traz. Não permite busca por período nem por CNPJ — só por NIRE já conhecido.
- **`jucesp-registros`**: pelo texto da descrição ("operações associadas a registro de dados cadastrais... envio de pedidos de abertura de empresa e notificação à RFB"), parece ser uma API de **envio** (usada por quem abre empresas, ex. contabilidades/cartórios), não de consulta. Não se aplica ao SindG.
- **`cdesp-emp-jucesp-emp-cnpj`**: consulta dados da JUCESP **usando CNPJ direto** como parâmetro (não exige saber o NIRE antes) — resolve a limitação da API por NIRE, mas ainda é consulta individual, não busca por período.
- **`cdesp-empresas`** ("CDESP-Empresas: JUCESP e CGE"): descrita como pesquisa de empresas do Estado de SP combinando fontes JUCESP + CGE — pelo nome/título (indica especificação OAS 3.0 completa) parece ser uma busca mais ampla que as demais, possivelmente com mais filtros. Não foi possível confirmar (ver bloqueio de acesso abaixo).

Ambas estão na categoria "para Governo" do catálogo, o que sugere modelo de acesso **credenciado/conveniado** (B2G), não uma chamada pública anônima como a do BrasilAPI usada hoje. **Confirmado de forma independente** (tanto pelo usuário quanto por tentativa de acesso direto à página de teste): a documentação completa e o console de teste dessas APIs exigem login na plataforma Integrador SP — provavelmente como organização credenciada, não login pessoal comum. Não foi possível ver o schema de resposta nem os parâmetros completos de `cdesp-empresas` por causa desse bloqueio.

**Conclusão da investigação**: para IE/NIRE individual, nenhuma das APIs muda a recomendação atual (seguem manuais). Mas `cdesp-empresas` ficou como uma pendência real de investigação — se ela de fato permitir busca por período/cidade (como o nome e a combinação JUCESP+CGE sugerem), pode ser uma alternativa mais estável que o CSV de Dados Abertos para `captacao-empresas-novas-jucesp.md`. Só dá para confirmar isso com acesso credenciado à plataforma.

## Impacto esperado
- Evita preenchimento automático incorreto.
- Preserva rastreabilidade e responsabilidade do operador.
- Permite evolução contratável sem comprometer o cadastro atual.

## Critério de aceite futuro
- Fonte oficial ou provedor confiável definido.
- Consulta auditada e com tratamento de indisponibilidade.
- Campo automático nunca sobrescreve valor manual sem confirmação explícita.
