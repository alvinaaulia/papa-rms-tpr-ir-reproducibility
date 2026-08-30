<?php

namespace Tests\Unit;

use App\Support\RoleNormalizer;
use Tests\TestCase;

class RoleNormalizerUnitTest extends TestCase
{
    public function test_normalize_aliases_to_canonical_role(): void
    {
        $this->assertSame('pm', RoleNormalizer::normalize('project manager'));
        $this->assertSame('pm', RoleNormalizer::normalize('PM'));
        $this->assertSame('direktur', RoleNormalizer::normalize('director'));
        $this->assertSame('hrd', RoleNormalizer::normalize('psdm'));
        $this->assertSame('karyawan', RoleNormalizer::normalize('employee'));
    }

    public function test_to_storage_value_maps_canonical_role_to_database_enum(): void
    {
        $this->assertSame('project manager', RoleNormalizer::toStorageValue('pm'));
        $this->assertSame('project manager', RoleNormalizer::toStorageValue('project manager'));
        $this->assertSame('direktur', RoleNormalizer::toStorageValue('director'));
        $this->assertSame('hrd', RoleNormalizer::toStorageValue('psdm'));
        $this->assertSame('karyawan', RoleNormalizer::toStorageValue('karyawan'));
    }

    public function test_matches_supports_mixed_aliases(): void
    {
        $this->assertTrue(RoleNormalizer::matches('project manager', ['pm']));
        $this->assertTrue(RoleNormalizer::matches('director', ['direktur']));
        $this->assertTrue(RoleNormalizer::matches('psdm', ['hrd']));
        $this->assertFalse(RoleNormalizer::matches('karyawan', ['hrd', 'pm']));
    }
}
