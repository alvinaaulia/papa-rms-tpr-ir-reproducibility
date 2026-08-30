<?php

namespace App\Support;

use App\Models\Project;
use App\Models\ProjectTeam;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Akses proyek berbasis project_team (PM per proyek), bukan users.role global.
 */
final class ProjectAccess
{
    /**
     * @return array<int, string>
     */
    private static function pmRoleAliases(): array
    {
        return [
            RoleNormalizer::PROJECT_MANAGER,
            'project manager',
            'project_manager',
            'project-manager',
        ];
    }

    public static function teamRowMarksUserAsPm(?ProjectTeam $row): bool
    {
        if (! $row) {
            return false;
        }

        if ($row->is_project_manager) {
            return true;
        }

        return RoleNormalizer::matches((string) ($row->role_in_project ?? ''), self::pmRoleAliases());
    }

    public static function isPmOfProject(string $userId, string $projectId): bool
    {
        if (Schema::hasColumn('projects', 'id_project_manager')
            && Project::where('id_project', $projectId)->where('id_project_manager', $userId)->exists()) {
            return true;
        }

        $teamRow = ProjectTeam::where('id_project', $projectId)
            ->where('id_user', $userId)
            ->first();

        return self::teamRowMarksUserAsPm($teamRow);
    }

    public static function isPmAnywhere(string $userId): bool
    {
        if (Schema::hasColumn('projects', 'id_project_manager')
            && Project::where('id_project_manager', $userId)->exists()) {
            return true;
        }

        return ProjectTeam::query()
            ->where('id_user', $userId)
            ->get()
            ->contains(fn (ProjectTeam $row) => self::teamRowMarksUserAsPm($row));
    }

    /**
     * @return Collection<int, string>
     */
    public static function projectIdsWhereUserIsPm(string $userId): Collection
    {
        $fromTeam = ProjectTeam::query()
            ->where('id_user', $userId)
            ->get()
            ->filter(fn (ProjectTeam $row) => self::teamRowMarksUserAsPm($row))
            ->pluck('id_project');

        $fromProjectColumn = collect();
        if (Schema::hasColumn('projects', 'id_project_manager')) {
            $fromProjectColumn = Project::query()
                ->where('id_project_manager', $userId)
                ->pluck('id_project');
        }

        return $fromTeam->merge($fromProjectColumn)->unique()->values();
    }

    public static function isMemberOfProject(string $userId, string $projectId): bool
    {
        return ProjectTeam::where('id_project', $projectId)
            ->where('id_user', $userId)
            ->exists();
    }

    public static function isNonPmMemberOfProject(string $userId, string $projectId): bool
    {
        $teamRow = ProjectTeam::where('id_project', $projectId)
            ->where('id_user', $userId)
            ->first();

        if (! $teamRow) {
            return false;
        }

        return ! self::teamRowMarksUserAsPm($teamRow);
    }
}
