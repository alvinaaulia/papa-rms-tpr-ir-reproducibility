<?php

namespace App\Support;

final class RoleNormalizer
{
    public const EMPLOYEE = 'karyawan';
    public const PROJECT_MANAGER = 'pm';
    public const HRD = 'hrd';
    public const DIRECTOR = 'direktur';

    /**
     * @return array<string, string>
     */
    private static function aliases(): array
    {
        return [
            'karyawan' => self::EMPLOYEE,
            'employee' => self::EMPLOYEE,

            'pm' => self::PROJECT_MANAGER,
            'project manager' => self::PROJECT_MANAGER,
            'project_manager' => self::PROJECT_MANAGER,
            'project-manager' => self::PROJECT_MANAGER,

            'hrd' => self::HRD,
            'psdm' => self::HRD,

            'direktur' => self::DIRECTOR,
            'director' => self::DIRECTOR,
        ];
    }

    public static function normalize(?string $role): string
    {
        $normalized = strtolower(trim((string) $role));
        if ($normalized === '') {
            return '';
        }

        return self::aliases()[$normalized] ?? $normalized;
    }

    /**
     * @param array<int, string> $roles
     * @return array<int, string>
     */
    public static function normalizeMany(array $roles): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn ($role) => self::normalize(is_string($role) ? $role : ''),
            $roles
        ))));
    }

    public static function toStorageValue(?string $role): string
    {
        return match (self::normalize($role)) {
            self::EMPLOYEE => 'karyawan',
            self::PROJECT_MANAGER => 'project manager',
            self::HRD => 'hrd',
            self::DIRECTOR => 'direktur',
            default => strtolower(trim((string) $role)),
        };
    }

    /**
     * @param array<int, string> $allowedRoles
     */
    public static function matches(?string $userRole, array $allowedRoles): bool
    {
        $normalizedUserRole = self::normalize($userRole);
        if ($normalizedUserRole === '') {
            return false;
        }

        return in_array($normalizedUserRole, self::normalizeMany($allowedRoles), true);
    }
}
