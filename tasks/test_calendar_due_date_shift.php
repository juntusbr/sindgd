<?php

/**
 * Teste da flag de prorrogação de vencimento em CalendarService.
 *
 * Não usa o banco da aplicação. Cria um SQLite em memória com tenants e holidays.
 *
 * Uso:
 *   php tasks/test_calendar_due_date_shift.php
 */

declare(strict_types=1);

$autoload = dirname(__DIR__) . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "vendor/autoload.php não encontrado.\n");
    exit(1);
}
require $autoload;

use App\Services\CalendarService;

if (!defined('BASE_PATH')) {
    define('BASE_PATH', sys_get_temp_dir() . '/sindg-calendar-due-date-test');
}

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "pdo_sqlite indisponível; teste não executado.\n");
    exit(1);
}

$failures = 0;

function assertSameDate(string $expected, string $actual, string $message): void
{
    global $failures;
    if ($expected === $actual) {
        fwrite(STDOUT, "OK  {$message}\n");
        return;
    }

    $failures++;
    fwrite(STDERR, "FALHA  {$message}: esperado {$expected}, obtido {$actual}\n");
}

function assertSameBool(bool $expected, bool $actual, string $message): void
{
    global $failures;
    if ($expected === $actual) {
        fwrite(STDOUT, "OK  {$message}\n");
        return;
    }

    $failures++;
    fwrite(STDERR, "FALHA  {$message}: esperado " . ($expected ? 'true' : 'false') . ', obtido ' . ($actual ? 'true' : 'false') . "\n");
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec(
    'CREATE TABLE tenants (
        id INTEGER PRIMARY KEY,
        shift_due_date_to_business_day INTEGER NOT NULL DEFAULT 0
    )'
);
$pdo->exec(
    'CREATE TABLE holidays (
        holiday_date TEXT NOT NULL,
        name TEXT NOT NULL,
        scope TEXT NOT NULL,
        tenant_id INTEGER NULL,
        city_id INTEGER NULL
    )'
);
$pdo->exec('INSERT INTO tenants (id, shift_due_date_to_business_day) VALUES (7, 0)');
$pdo->exec("INSERT INTO holidays (holiday_date, name, scope, tenant_id, city_id) VALUES ('2026-11-30', 'Feriado teste', 'national', NULL, NULL)");

$calendar = new CalendarService($pdo);
$saturday = new DateTimeImmutable('2026-11-28');
$tenantId = 7;

assertSameDate(
    '2026-11-28',
    $calendar->getEffectiveDueDate($saturday, null, $tenantId)->format('Y-m-d'),
    'desligada mantém sábado'
);
assertSameBool(false, $calendar->shiftsDueDateToBusinessDay($tenantId), 'leitura inicial desligada');

$calendar->saveShiftDueDateToBusinessDay($tenantId, true);
CalendarService::clearCache();

assertSameDate(
    '2026-12-01',
    $calendar->getEffectiveDueDate($saturday, null, $tenantId)->format('Y-m-d'),
    'ligada prorroga sábado com feriado na segunda'
);

$pdo->exec('DELETE FROM holidays');
CalendarService::clearCache();

assertSameDate(
    '2026-11-30',
    $calendar->getEffectiveDueDate($saturday, 15, $tenantId)->format('Y-m-d'),
    'ligada prorroga sábado para segunda sem feriado'
);

$calendar->saveShiftDueDateToBusinessDay($tenantId, false);
CalendarService::clearCache();

assertSameDate(
    '2026-11-28',
    $calendar->getEffectiveDueDate($saturday, 15, $tenantId)->format('Y-m-d'),
    'desligada de novo mantém sábado'
);

$pdo->exec('UPDATE tenants SET shift_due_date_to_business_day = 1 WHERE id = 7');
assertSameBool(false, $calendar->shiftsDueDateToBusinessDay($tenantId), 'cache da flag permanece até clearCache');
CalendarService::clearCache();
assertSameBool(true, $calendar->shiftsDueDateToBusinessDay($tenantId), 'clearCache relê a flag');

exit($failures > 0 ? 1 : 0);
