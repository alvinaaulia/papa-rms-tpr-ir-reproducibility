<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ContractPdfController extends Controller
{
  public function employee(Request $request): Response
  {
    return $this->generate($request, ['karyawan']);
  }

  public function pm(Request $request): Response
  {
    return $this->generate($request, ['pm', 'project manager']);
  }

  public function hrd(Request $request): Response
  {
    return $this->generate($request, ['hrd']);
  }

  public function director(Request $request): Response
  {
    return $this->generate($request, ['direktur', 'director']);
  }

  /**
   * @param  array<int, string>  $allowedRoles
   */
  private function generate(Request $request, array $allowedRoles): Response
  {
    $user = $request->user();
    if (! $user) {
      abort(401, 'Unauthenticated');
    }

    $role = strtolower((string) ($user->role ?? ''));
    if (! in_array($role, $allowedRoles, true)) {
      abort(403, 'Role tidak diizinkan');
    }

    $contractId = $request->string('id')->toString();
    if ($contractId === '') {
      abort(422, 'ID kontrak wajib diisi.');
    }

    $contract = Contract::query()
      ->with(['user.profiles'])
      ->where('id_contract', $contractId)
      ->first();

    if (! $contract) {
      abort(404, 'Kontrak tidak ditemukan.');
    }

    if ($role === 'karyawan' && (string) $contract->id_user !== (string) $user->id) {
      abort(403, 'Anda tidak berhak mengakses kontrak ini.');
    }

    $employee = $contract->user;
    $profile = $employee?->profiles;

    $gender = match ($profile?->gender) {
      'male' => 'LAKI-LAKI',
      'female' => 'PEREMPUAN',
      default => '-',
    };

    $birthDate = $profile?->date_of_birth
      ? Carbon::parse($profile->date_of_birth)->translatedFormat('d F Y')
      : '-';

    $contractDate = $contract->contract_date
      ? Carbon::parse($contract->contract_date)->translatedFormat('d F Y')
      : '-';

    $startDate = $contract->start_contract
      ? Carbon::parse($contract->start_contract)->translatedFormat('d F Y')
      : '-';

    $endDate = $contract->end_contract
      ? Carbon::parse($contract->end_contract)->translatedFormat('d F Y')
      : '-';

    $cssPath = public_path('css/hrd/pdf-employment-contract.css');
    $css = is_file($cssPath) ? (file_get_contents($cssPath) ?: '') : '';

    $pdf = Pdf::loadView('shared.employment-contract-pdf', [
      'is_pdf' => true,
      'inline_css' => $css,
      'contract_number' => $contract->contract_number,
      'contract_date' => $contractDate,
      'employee_name' => $employee?->name ?? '-',
      'nik' => $profile?->nik ?: '-',
      'gender' => $gender,
      'birth_place' => $profile?->birth_place ?: '-',
      'birth_date' => $birthDate,
      'address' => $profile?->address ?: '-',
      'position' => $profile?->type_of_employment ?: 'Karyawan',
      'start_contract' => $startDate,
      'end_contract' => $endDate,
      'leave_stock' => $contract->leave_stock ?? 0,
      'status' => $contract->status,
      'printed_at' => now()->translatedFormat('d F Y'),
    ])->setPaper('a4', 'portrait');

    $filename = 'kontrak-'.preg_replace('/[^a-zA-Z0-9_-]/', '-', (string) $contract->contract_number).'.pdf';

    return $pdf->stream($filename);
  }
}
