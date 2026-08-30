<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\PresenceRecapController;
use App\Models\Presence;
use App\Models\Profile;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PresencePdfController extends Controller
{
  private const MONTH_NAMES = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
  ];

  public function employee(Request $request): Response
  {
    return $this->generate($request, 'employee');
  }

  public function pm(Request $request): Response
  {
    return $this->generate($request, 'pm');
  }

  public function hrd(Request $request): Response
  {
    return $this->generate($request, 'hrd');
  }

  public function director(Request $request): Response
  {
    return $this->generate($request, 'director');
  }

  private function generate(Request $request, string $context): Response
  {
    $user = $request->user();
    if (! $user) {
      abort(401, 'Unauthenticated');
    }

    $role = strtolower((string) ($user->role ?? ''));
    $this->assertRole($role, $context);

    $targetUserId = $this->resolveTargetUserId($request, $context, $user);
    $targetUser = User::query()->find($targetUserId);
    if (! $targetUser) {
      abort(404, 'Karyawan tidak ditemukan.');
    }

    [$startDate, $endDate, $bulan, $tahun] = $this->parseDateRange($request);

    $presences = Presence::query()
      ->where('id_user', $targetUserId)
      ->whereBetween('date', [$startDate, $endDate])
      ->orderBy('date')
      ->get();

    $recap = app(PresenceRecapController::class);
    $records = $presences->map(fn ($p) => $recap->formatPresenceRecord($p))->values()->all();
    $summary = $recap->buildSummary($presences);

    $profile = Profile::query()->where('id_user', $targetUserId)->first();

    $cssMap = [
      'employee' => 'css/pdf-presence.css',
      'pm' => 'css/pm/presence.css',
      'hrd' => 'css/hrd/pdf-presence.css',
      'director' => 'css/director/pdf-presence.css',
    ];
    $cssPath = public_path($cssMap[$context] ?? $cssMap['employee']);
    $css = is_file($cssPath) ? (file_get_contents($cssPath) ?: '') : '';

    $bulanName = self::MONTH_NAMES[(int) $bulan] ?? (string) $bulan;

    $view = $context === 'employee' ? 'karyawan.pdf-presence' : 'shared.presence-daily-pdf';

    $pdf = Pdf::loadView($view, [
      'is_pdf' => true,
      'inline_css' => $css,
      'employee' => [
        'name' => $targetUser->name,
        'nip' => $profile?->nip ?: ($profile?->nik ?: '-'),
        'position' => $profile?->type_of_employment ?: ($targetUser->role ?? '-'),
      ],
      'records' => $records,
      'summary' => $summary,
      'period' => ['start_date' => $startDate, 'end_date' => $endDate],
      'bulan' => $bulanName,
      'tahun' => $tahun,
      'printed_at' => now(),
    ])->setPaper('a4', 'portrait');

    $filename = 'absensi-'.strtolower($bulanName).'-'.$tahun.'.pdf';

    return $pdf->stream($filename);
  }

  private function assertRole(string $role, string $context): void
  {
    $allowed = match ($context) {
      'employee' => ['karyawan'],
      'pm' => ['pm', 'project manager'],
      'hrd' => ['hrd'],
      'director' => ['direktur', 'director'],
      default => [],
    };

    if (! in_array($role, $allowed, true)) {
      abort(403, 'Role tidak diizinkan');
    }
  }

  private function resolveTargetUserId(Request $request, string $context, User $user): string
  {
    if (in_array($context, ['employee', 'pm'], true)) {
      return (string) $user->id;
    }

    $idUser = $request->string('id_user')->toString();
    if ($idUser === '') {
      abort(422, 'Pilih karyawan terlebih dahulu.');
    }

    return $idUser;
  }

  /**
   * @return array{0: string, 1: string, 2: int, 3: int}
   */
  private function parseDateRange(Request $request): array
  {
    if ($request->has('start_date') && $request->has('end_date')) {
      $start = Carbon::parse($request->start_date)->format('Y-m-d');
      $end = Carbon::parse($request->end_date)->format('Y-m-d');
      $bulan = (int) Carbon::parse($start)->month;
      $tahun = (int) Carbon::parse($start)->year;

      return [$start, $end, $bulan, $tahun];
    }

    $bulan = (int) $request->get('bulan', now()->month);
    $tahun = (int) $request->get('tahun', now()->year);
    $start = Carbon::createFromDate($tahun, $bulan, 1)->format('Y-m-d');
    $end = Carbon::createFromDate($tahun, $bulan, 1)->endOfMonth()->format('Y-m-d');

    return [$start, $end, $bulan, $tahun];
  }
}
