<?php

namespace App\Support;

use App\Models\AppSetting;
use App\Models\SupplierCertificate;

/**
 * Supplier certificates that must be in date before anyone from that
 * supplier can be signed in on site. None chosen, nothing is blocked.
 */
class ContractorDocuments
{
    private const KEY = 'contractors.required_documents';

    /** Insurance that a supplier can extend to its subcontractors. */
    private const COVERS_SUBCONTRACTORS = ['public_liability', 'employers_liability'];

    /**
     * @return list<string>
     */
    public static function required(): array
    {
        $saved = json_decode((string) AppSetting::get(self::KEY), true);

        return array_values(array_intersect(array_keys(SupplierCertificate::TYPES), is_array($saved) ? $saved : []));
    }

    /**
     * @param  list<string>  $types
     */
    public static function save(array $types): void
    {
        AppSetting::put(self::KEY, json_encode(array_values(array_intersect(array_keys(SupplierCertificate::TYPES), $types))));
    }

    /**
     * What stops someone from the supplier signing in, one line per
     * certificate, such as "ISO 45001 (health and safety) ran out on 3 Nov 2026".
     *
     * @return list<string>
     */
    public static function problems(int $supplierId, bool $forSubcontractor = false): array
    {
        $problems = [];
        foreach (self::required() as $type) {
            $subcontracted = $forSubcontractor && in_array($type, self::COVERS_SUBCONTRACTORS, true);
            if (SupplierCertificate::inDateUntil($supplierId, $type, $subcontracted) !== null) {
                continue;
            }
            $certificate = SupplierCertificate::where('supplier_id', $supplierId)->where('type', $type)->first();
            $label = SupplierCertificate::TYPES[$type];
            $problems[] = match (true) {
                $certificate === null => "{$label} isn’t on record",
                $certificate->state() === 'expired' => "{$label} ran out on {$certificate->expires_on->format('j M Y')}",
                default => "{$label} doesn’t cover subcontractors",
            };
        }

        return $problems;
    }
}
