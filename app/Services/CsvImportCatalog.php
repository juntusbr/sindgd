<?php

declare(strict_types=1);

namespace App\Services;

final class CsvImportCatalog
{
    private const HEADER_MAP_CONTRIBUINTES = [
        'ativo' => 'status',
        'código' => 'external_code', 'codigo' => 'external_code', 'cod' => 'external_code',
        'código externo' => 'external_code', 'codigo externo' => 'external_code', 'external_code' => 'external_code',
        'contribuinte' => 'razao_social', 'nome' => 'razao_social', 'razao social' => 'razao_social', 'razão social' => 'razao_social', 'razao_social' => 'razao_social',
        'fantasia' => 'nome_fantasia', 'nome fantasia' => 'nome_fantasia', 'nome_fantasia' => 'nome_fantasia',
        'cnpj' => 'cnpj', 'cgc' => 'cnpj',
        'inscrição estadual' => 'ie', 'inscricao estadual' => 'ie', 'ie' => 'ie',
        'nire' => 'nire',
        'telefone' => 'phone', 'fone' => 'phone', 'phone' => 'phone',
        'email principal' => 'email_1', 'email' => 'email_1', 'e-mail' => 'email_1', 'email_1' => 'email_1', 'email1' => 'email_1',
        'email 2' => 'email_2', 'e-mail 2' => 'email_2', 'email_2' => 'email_2', 'email2' => 'email_2',
        'email 3' => 'email_3', 'e-mail 3' => 'email_3', 'email_3' => 'email_3', 'email3' => 'email_3',
        'cep' => 'zip_code', 'zip_code' => 'zip_code',
        'logradouro' => 'address', 'endereço' => 'address', 'endereco' => 'address', 'address' => 'address',
        'número' => 'number', 'numero' => 'number', 'number' => 'number',
        'bairro' => 'district', 'district' => 'district',
        'complemento' => 'complement', 'complement' => 'complement',
        'cidade' => 'city_name', 'cidade_nome' => 'city_name', 'city_name' => 'city_name', 'city' => 'city_name',
        'uf' => 'city_uf', 'city_uf' => 'city_uf', 'estado' => 'city_uf',
        'cnae' => 'cnae_code', 'cnae_code' => 'cnae_code',
        'regime' => 'regime_name', 'regime_name' => 'regime_name', 'tpempresa_descricao' => 'regime_name', 'tpempresa descrição' => 'regime_name', 'tpempresa descricao' => 'regime_name',
        'tpempresa' => 'legacy_company_type_code',
        'porte' => 'size_acronym', 'company_size_acronym' => 'size_acronym',
        'escritório' => 'accountant_code', 'escritorio' => 'accountant_code',
        'escrit_nome' => 'accountant', 'escritório nome' => 'accountant', 'escritorio nome' => 'accountant',
        'accountant_name' => 'accountant', 'contador' => 'accountant',
        'data cadastro' => 'registered_at', 'data de cadastro' => 'registered_at', 'registered_at' => 'registered_at',
        'capital social' => 'capital_social', 'capital_social' => 'capital_social',
        'repis' => 'status_repis', 'status repis' => 'status_repis', 'status_repis' => 'status_repis',
        'mala direta' => 'direct_mail_enabled', 'direct_mail_enabled' => 'direct_mail_enabled',
        'certificado bloqueado' => 'certificate_blocked', 'certificate_blocked' => 'certificate_blocked',
        'observações' => 'notes', 'observacoes' => 'notes', 'notes' => 'notes',
        'tipos de contribuição' => 'contribution_types', 'tipos de contribuicao' => 'contribution_types', 'contribution_types' => 'contribution_types',
        'status' => 'status',
    ];

    private const HEADER_MAP_ESCRITORIOS = [
        'código' => 'external_code', 'codigo' => 'external_code', 'cod' => 'external_code',
        'código externo' => 'external_code', 'codigo externo' => 'external_code', 'external_code' => 'external_code',
        'escritório' => 'name', 'escritorio' => 'name', 'nome' => 'name', 'name' => 'name',
        'fantasia' => 'trade_name', 'trade_name' => 'trade_name',
        'documento' => 'document', 'cnpj' => 'document', 'cpf' => 'document', 'document' => 'document',
        'crc' => 'crc_number', 'crc_number' => 'crc_number',
        'status crc' => 'crc_status', 'crc_status' => 'crc_status',
        'responsável' => 'responsible_name', 'responsavel' => 'responsible_name', 'responsible_name' => 'responsible_name',
        'responsável rh' => 'responsavel_rh', 'responsavel rh' => 'responsavel_rh', 'responsavel_rh' => 'responsavel_rh',
        'cep' => 'zip_code', 'zip_code' => 'zip_code',
        'logradouro' => 'address', 'endereço' => 'address', 'endereco' => 'address', 'address' => 'address',
        'número' => 'number', 'numero' => 'number', 'number' => 'number',
        'bairro' => 'district', 'district' => 'district',
        'complemento' => 'complement', 'complement' => 'complement',
        'cidade' => 'city', 'cidade_nome' => 'city', 'cidade nome' => 'city', 'city' => 'city',
        'código cidade' => 'city_code', 'codigo cidade' => 'city_code', 'codigo_cidade' => 'city_code', 'city_code' => 'city_code',
        'uf' => 'uf',
        'status' => 'status',
        'email principal' => 'email', 'email' => 'email',
        'email 2' => 'email_2', 'e-mail 2' => 'email_2', 'email_2' => 'email_2', 'email2' => 'email_2',
        'email 3' => 'email_3', 'e-mail 3' => 'email_3', 'email_3' => 'email_3', 'email3' => 'email_3',
        'telefone principal' => 'phone', 'fone' => 'phone', 'telefone' => 'phone', 'phone' => 'phone',
        'fax' => 'fax',
        'contato principal' => 'contact_name', 'contact_name' => 'contact_name',
        'cargo contato' => 'contact_role', 'contact_role' => 'contact_role',
        'observações' => 'notes', 'observacoes' => 'notes', 'notes' => 'notes',
    ];

    private const HEADER_MAP_CIDADES = [
        'cidade' => 'name', 'nome' => 'name', 'name' => 'name',
        'uf' => 'uf',
        'ibge' => 'code_ibge', 'código ibge' => 'code_ibge', 'code_ibge' => 'code_ibge',
        'status' => 'status',
    ];

    private const HEADER_MAP_CNAES = [
        'cnae' => 'cnae_code', 'código' => 'cnae_code', 'codigo' => 'cnae_code', 'cnae_code' => 'cnae_code',
        'descrição' => 'description', 'descricao' => 'description', 'description' => 'description',
        'status' => 'status',
    ];

    private const HEADER_MAP_REGIMES = [
        'regime' => 'name', 'nome' => 'name', 'name' => 'name',
        'código' => 'code', 'codigo' => 'code', 'code' => 'code',
        'status' => 'status',
    ];

    private const HEADER_MAP_PORTES = [
        'porte' => 'name', 'nome' => 'name', 'name' => 'name',
        'sigla' => 'acronym', 'acronym' => 'acronym',
        'status' => 'status',
    ];

    private const HEADER_MAP_VINCULOS = [
        'cnpj' => 'cnpj',
        'contribuinte' => 'razao_social',
        'tipo de contribuição' => 'contribution_type', 'tipo de contribuicao' => 'contribution_type', 'contribution_type' => 'contribution_type',
        'status' => 'status',
    ];

    private const HEADER_MAP_TIPOS_CONTRIBUICAO = [
        'tipo de contribuição' => 'description', 'tipo de contribuicao' => 'description', 'descrição' => 'description', 'descricao' => 'description', 'description' => 'description',
        'periodicidade' => 'periodicity', 'periodicity' => 'periodicity',
        'cálculo' => 'calculation_strategy', 'calculo' => 'calculation_strategy', 'calculation_strategy' => 'calculation_strategy',
        'conta bancária id' => 'bank_account_id', 'conta bancaria id' => 'bank_account_id', 'bank_account_id' => 'bank_account_id',
        'incluir tarifa' => 'include_bank_fee', 'include_bank_fee' => 'include_bank_fee',
        'multa %' => 'fine_percent', 'fine_percent' => 'fine_percent',
        'juros % mensal' => 'monthly_interest_percent', 'monthly_interest_percent' => 'monthly_interest_percent',
        'instrução 1' => 'instruction_1', 'instrucao 1' => 'instruction_1', 'instruction_1' => 'instruction_1',
        'instrução 2' => 'instruction_2', 'instrucao 2' => 'instruction_2', 'instruction_2' => 'instruction_2',
        'instrução 3' => 'instruction_3', 'instrucao 3' => 'instruction_3', 'instruction_3' => 'instruction_3',
        'instrução 4' => 'instruction_4', 'instrucao 4' => 'instruction_4', 'instruction_4' => 'instruction_4',
        'obrigatório certificado' => 'is_required_for_certificate', 'obrigatorio certificado' => 'is_required_for_certificate', 'is_required_for_certificate' => 'is_required_for_certificate',
        'status' => 'status',
    ];

    private const HEADER_MAP_CONTRIBUINTES_RF = [
        'cnpj'               => 'cnpj',
        'razão social'       => 'razao_social', 'razao social'       => 'razao_social',
        'porte'              => 'size_name_rf',
        'capital social'     => 'capital_social',
        'data de abertura'   => 'registered_at',
        'nome fantasia'      => 'nome_fantasia',
        'situação cadastral' => 'situacao_cadastral', 'situacao cadastral' => 'situacao_cadastral',
        'telefone'           => 'phone', 'telefone principal' => 'phone',
        'e-mail'             => 'email_1', 'email' => 'email_1',
        'município ibge'     => 'city_ibge', 'municipio ibge' => 'city_ibge',
        'tipo logradouro'    => 'address_type',
        'logradouro'         => 'address',
        'número'             => 'number', 'numero' => 'number',
        'complemento'        => 'complement',
        'bairro'             => 'district',
        'cep'                => 'zip_code',
        'uf'                 => 'city_uf', 'estado' => 'city_uf',
        'município'          => 'city_name', 'municipio' => 'city_name', 'cidade' => 'city_name',
        'cnae principal'     => 'cnae_code', 'atividade principal código' => 'cnae_code', 'atividade principal codigo' => 'cnae_code',
        'descrição cnae'     => 'cnae_description', 'descricao cnae' => 'cnae_description',
        'atividade principal' => 'cnae_description',
    ];

    private const HEADER_MAP_CCT = [
        'tipo de contribuição' => 'contribution_type', 'tipo de contribuicao' => 'contribution_type', 'contribution_type' => 'contribution_type',
        'exercício' => 'exercise_year', 'exercicio' => 'exercise_year', 'exercise_year' => 'exercise_year',
        'versão' => 'version', 'versao' => 'version', 'version' => 'version',
        'porte' => 'size_acronym', 'company_size_acronym' => 'size_acronym',
        'faixa inicial' => 'range_start', 'range_start' => 'range_start',
        'faixa final' => 'range_end', 'range_end' => 'range_end',
        'alíquota %' => 'aliquot', 'aliquota %' => 'aliquot', 'aliquot' => 'aliquot',
        'parcela adicional' => 'add_amount', 'add_amount' => 'add_amount',
        'valor mínimo' => 'min_amount', 'valor minimo' => 'min_amount', 'min_amount' => 'min_amount',
        'valor máximo' => 'max_amount', 'valor maximo' => 'max_amount', 'max_amount' => 'max_amount',
        'data decisão' => 'decision_date', 'data decisao' => 'decision_date', 'decision_date' => 'decision_date',
        'vencimento padrão' => 'standard_due_date', 'vencimento padrao' => 'standard_due_date', 'standard_due_date' => 'standard_due_date',
        'descrição impressa' => 'row_description', 'descricao impressa' => 'row_description', 'row_description' => 'row_description',
        'status' => 'status',
    ];

    private const HEADER_MAP_CONTRIBUINTES_INATIVACAO = [
        'cnpj' => 'cnpj', 'cgc' => 'cnpj',
        'motivo' => 'reason', 'motivo cancelamento' => 'reason', 'motivo do cancelamento' => 'reason',
        'dt.cancelado' => 'canceled_at', 'dt_cancelado' => 'canceled_at',
        'data cancelamento' => 'canceled_at', 'data de cancelamento' => 'canceled_at', 'cancelado em' => 'canceled_at',
    ];

    private const CSV_TYPES = [
        'contribuintes_completo', 'contribuintes_legado', 'contribuintes_inativacao',
        'escritorios_completo', 'escritorios_legado',
        'cidades', 'cnaes', 'tipos_contribuicao', 'cct_tabelas',
    ];

    private const TYPE_ALIASES = [
        'contribuintes' => 'contribuintes_completo',
        'contribuintes_certificados' => 'contribuintes_legado',
        'escritorios' => 'escritorios_completo',
        'escritorios_certificados' => 'escritorios_legado',
    ];

    private const DISABLED_TYPES = [
        'contribuintes_rf' => 'A importação RF/CNPJá foi desabilitada até o suporte a XLSX multiaba.',
        'vinculos_contribuicao' => 'Vínculos de contribuição agora devem ser definidos durante a importação de contribuintes.',
        'regimes' => 'Regimes tributários devem ser gerenciados em Cadastros Base.',
        'portes' => 'Portes de empresa devem ser gerenciados em Cadastros Base.',
    ];

    private const CERTIFICATES_COMPANY_COLUMNS = [
        'ATIVO', 'CODIGO', 'NOME', 'CGC', 'TELEFONE', 'CIDADE_NOME', 'ENDERECO',
        'NUMERO', 'COMPLEMENTO', 'BAIRRO', 'CEP', 'UF', 'EMAIL1', 'EMAIL2', 'EMAIL3',
        'ESCRITORIO', 'ESCRIT_NOME', 'TPEMPRESA', 'TPEMPRESA_DESCRICAO',
    ];

    private const CERTIFICATES_ACCOUNTANT_COLUMNS = [
        'codigo', 'nome', 'fantasia', 'email', 'email2', 'email3', 'endereco',
        'bairro', 'cep', 'cidade', 'cidade_nome', 'uf', 'fone', 'fax', 'responsavel',
    ];

    /** @return list<string> */
    public function types(): array
    {
        return self::CSV_TYPES;
    }

    public function isValidType(string $type): bool
    {
        return in_array($this->normalizeType($type), self::CSV_TYPES, true);
    }

    public function normalizeType(string $type): string
    {
        return self::TYPE_ALIASES[$type] ?? $type;
    }

    public function disabledTypeMessage(string $type): ?string
    {
        return self::DISABLED_TYPES[$type] ?? null;
    }

    /** @return array{0: string, 1: list<string>} */
    public function template(string $type): array
    {
        return match ($this->normalizeType($type)) {
            'contribuintes_completo' => ['template_contribuintes_completo.csv', [
                'Razão Social', 'Fantasia', 'CNPJ', 'Inscrição Estadual', 'NIRE', 'Telefone',
                'Email Principal', 'Email 2', 'Email 3', 'CEP', 'Logradouro', 'Número', 'Bairro',
                'Complemento', 'Cidade', 'UF', 'CNAE', 'Regime', 'Porte',
                'Data Cadastro', 'Capital Social', 'Observações',
            ]],
            'contribuintes_legado' => ['template_contribuintes_legado_certificados.csv', self::CERTIFICATES_COMPANY_COLUMNS],
            'contribuintes_inativacao' => ['template_contribuintes_inativacao.csv', ['CNPJ', 'Motivo', 'Data Cancelamento']],
            'escritorios_completo' => ['template_escritorios_completo.csv', [
                'Código Externo', 'Escritório', 'Fantasia', 'Documento', 'CRC', 'Status CRC', 'Responsável',
                'Responsável RH', 'CEP', 'Logradouro', 'Número', 'Bairro', 'Complemento',
                'Cidade', 'UF', 'Status', 'Email Principal', 'Email 2', 'Email 3', 'Telefone Principal', 'Fax',
                'Contato Principal', 'Cargo Contato', 'Observações',
            ]],
            'escritorios_legado' => ['template_escritorios_legado_certificados.csv', self::CERTIFICATES_ACCOUNTANT_COLUMNS],
            'cidades' => ['template_cidades.csv', ['Cidade', 'UF', 'IBGE', 'Status']],
            'cnaes' => ['template_cnaes.csv', ['CNAE', 'Descrição', 'Status']],
            'tipos_contribuicao' => ['template_tipos_contribuicao.csv', [
                'Tipo de Contribuição', 'Periodicidade', 'Cálculo', 'Conta Bancária ID',
                'Incluir Tarifa', 'Multa %', 'Juros % Mensal', 'Instrução 1', 'Instrução 2',
                'Instrução 3', 'Instrução 4', 'Obrigatório Certificado', 'Status',
            ]],
            'cct_tabelas' => ['template_cct_tabelas.csv', [
                'Tipo de Contribuição', 'Exercício', 'Versão', 'Porte', 'Faixa Inicial',
                'Faixa Final', 'Alíquota %', 'Parcela Adicional', 'Valor Mínimo',
                'Valor Máximo', 'Data Decisão', 'Vencimento Padrão', 'Descrição Impressa', 'Status',
            ]],
            default => ['template_contribuintes_completo.csv', [
                'Razão Social', 'Fantasia', 'CNPJ', 'Inscrição Estadual', 'NIRE', 'Telefone',
                'Email Principal', 'Email 2', 'Email 3', 'CEP', 'Logradouro', 'Número', 'Bairro',
                'Complemento', 'Cidade', 'UF', 'CNAE', 'Regime', 'Porte',
                'Data Cadastro', 'Capital Social', 'Observações',
            ]],
        };
    }

    /** @return array<string, string> */
    public function headerMap(string $type): array
    {
        return match ($this->normalizeType($type)) {
            'contribuintes_completo', 'contribuintes_legado' => self::HEADER_MAP_CONTRIBUINTES,
            'contribuintes_inativacao' => self::HEADER_MAP_CONTRIBUINTES_INATIVACAO,
            'escritorios_completo', 'escritorios_legado' => self::HEADER_MAP_ESCRITORIOS,
            'cidades' => self::HEADER_MAP_CIDADES,
            'cnaes' => self::HEADER_MAP_CNAES,
            'tipos_contribuicao' => self::HEADER_MAP_TIPOS_CONTRIBUICAO,
            'cct_tabelas' => self::HEADER_MAP_CCT,
            default => self::HEADER_MAP_CONTRIBUINTES,
        };
    }

    public function delimiter(string $type): string
    {
        return $this->isCertificateType($type) ? ',' : ';';
    }

    public function isCertificateType(string $type): bool
    {
        return in_array($this->normalizeType($type), ['contribuintes_legado', 'escritorios_legado'], true);
    }
}
