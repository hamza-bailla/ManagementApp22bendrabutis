<?php

declare(strict_types=1);

function budgetParseCents(string $value): ?int
{
    $value = trim(str_replace(',', '.', $value));
    if (!preg_match('/^(\d{1,10})(?:\.(\d{1,2}))?$/', $value, $matches)) return null;
    $fraction = str_pad($matches[2] ?? '', 2, '0');
    return ((int)$matches[1] * 100) + (int)$fraction;
}

function budgetCentsFromDb(string|int|null $value): int
{
    return budgetParseCents((string)($value ?? '0')) ?? 0;
}

function budgetDecimal(int $cents): string
{
    return intdiv($cents, 100) . '.' . str_pad((string)($cents % 100), 2, '0', STR_PAD_LEFT);
}

function budgetEuro(int $cents): string
{
    $sign = $cents < 0 ? '-' : '';
    $absolute = abs($cents);
    return $sign . number_format(intdiv($absolute, 100), 0, ',', ' ') . ',' . str_pad((string)($absolute % 100), 2, '0', STR_PAD_LEFT) . ' €';
}
function budgetPaymentStatus(int $totalCents, int $paidCents): string
{
    if ($paidCents <= 0) return 'Unpaid';
    return $paidCents >= $totalCents ? 'Paid' : 'Partially Paid';
}

function logBudgetActivity(int $actorId, string $action, string $subjectType, int $subjectId, ?array $oldValues = null, ?array $newValues = null): void
{
    db()->prepare('INSERT INTO activity_logs (actor_id,action,subject_type,subject_id,old_values,new_values) VALUES (?,?,?,?,?,?)')
        ->execute([$actorId, $action, $subjectType, $subjectId, $oldValues === null ? null : json_encode($oldValues, JSON_THROW_ON_ERROR), $newValues === null ? null : json_encode($newValues, JSON_THROW_ON_ERROR)]);
}

