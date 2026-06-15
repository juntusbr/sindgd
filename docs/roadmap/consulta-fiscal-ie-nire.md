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

## Impacto esperado
- Evita preenchimento automático incorreto.
- Preserva rastreabilidade e responsabilidade do operador.
- Permite evolução contratável sem comprometer o cadastro atual.

## Critério de aceite futuro
- Fonte oficial ou provedor confiável definido.
- Consulta auditada e com tratamento de indisponibilidade.
- Campo automático nunca sobrescreve valor manual sem confirmação explícita.
