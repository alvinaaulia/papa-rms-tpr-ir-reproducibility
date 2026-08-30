@extends('layouts.app')

@section('title', 'Profil')

@section('main')
    @php
        $user = $profileUser ?? auth()->user();
        $profile = $profileData ?? $user?->profiles;
        $education = $lastEducation ?? null;
        $experience = $experienceData ?? null;

        $employmentLabels = [
            'tetap' => 'Karyawan Tetap',
            'freelance' => 'Karyawan Freelance',
            // Legacy support for existing records before normalization.
            'online' => 'Karyawan Tetap',
            'offline' => 'Karyawan Tetap',
        ];
        $genderLabels = [
            'male' => 'Laki-laki',
            'female' => 'Perempuan',
        ];

        $employmentTypeKey = strtolower((string) ($profile?->type_of_employment ?? ''));
        $genderKey = strtolower((string) ($profile?->gender ?? ''));

        $profileName = $profile?->name ?: ($user?->name ?? '-');
        $email = $user?->email ?? '-';
        $employmentType = $employmentLabels[$employmentTypeKey] ?? '-';
        $gender = $genderLabels[$genderKey] ?? '-';

        $photoPath = (string) ($profile?->photo ?? '');
        $photoUrl = $photoPath !== ''
            ? (\Illuminate\Support\Str::startsWith($photoPath, ['http://', 'https://'])
                ? $photoPath
                : (\Illuminate\Support\Str::startsWith($photoPath, 'storage/')
                    ? asset($photoPath)
                    : asset('storage/' . ltrim($photoPath, '/'))))
            : asset('images/avatar-1.png');
        $photoFileName = $photoPath !== '' ? basename($photoPath) : '-';

        $certificatePath = (string) ($education?->sertificate ?? '');
        $certificateFileName = $certificatePath !== '' ? basename($certificatePath) : '-';
    @endphp

    <div class="main-content">
        <section class="section">
            <div class="section-header">
                <h1>Profil</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('dashboard-employee') }}">Dashboard</a></div>
                    <div class="breadcrumb-item">Profil</div>
                </div>
            </div>

            <div class="section-body">
                <div class="row">
                    <div class="title-leave" style="padding-left: 20px; margin-bottom: 2rem;">
                        <div class="title-lead">
                            Profilku
                        </div>
                        <div class="sub-lead" style="font-size: 1rem; padding-left: 20px">
                            Data Pribadi Kamu
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="card-profile">
                            <div class="top-element">
                                <h4>Profil Saya</h4>
                            </div>
                            <div class="profile-picture">
                                <div class="pfp-img">
                                    <img src="{{ $photoUrl }}" alt="profile">
                                </div>
                                <div class="profile-name">
                                    <h1>{{ $profileName }}</h1>
                                    <p>{{ $email }}</p>
                                </div>
                            </div>
                            <div class="button-edit">
                                <div class="edit-profile" style="margin-bottom: 2rem;">
                                    <a href="{{ route('edit-profile') }}"> Edit Profil </a>
                                </div>
                            </div>
                        </div>
                        <div class="card">
                            <div class="card-header-leave">
                                <h4>Data Karyawan</h4>
                            </div>
                            <div class="card-body">
                                <div class="employee-data">
                                    <div class="form-employee">
                                        <label>NIP</label>
                                        <input type="text" class="form-control" value="{{ $profile?->nip ?? '-' }}"
                                            readonly>
                                    </div>
                                    <div class="form-employee">
                                        <label>Nama Karyawan</label>
                                        <input type="text" class="form-control" value="{{ $profileName }}" readonly>
                                    </div>
                                    <div class="form-employee">
                                        <label>Email</label>
                                        <input type="text" class="form-control" value="{{ $email }}" readonly>
                                    </div>
                                    <div class="form-employee">
                                        <label>Jenis Karyawan</label>
                                        <input type="text" class="form-control" value="{{ $employmentType }}" readonly>
                                    </div>
                                    <div class="form-employee">
                                        <label>NPWP</label>
                                        <input type="text" class="form-control"
                                            value="{{ $profile?->npwp_number ?? '-' }}" readonly>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="card">
                            <div class="card-header-leave">
                                <h4>Form Data Karyawan</h4>
                            </div>
                            <div class="card-body">
                                <div class="employee-data">
                                    <div class="form-employee">
                                        <label>Jenis Kelamin</label>
                                        <input type="text" class="form-control" value="{{ $gender }}" readonly>
                                    </div>
                                    <div class="form-employee">
                                        <label>Tempat Lahir</label>
                                        <input type="text" class="form-control"
                                            value="{{ $profile?->birth_place ?? '-' }}" readonly>
                                    </div>
                                    <div class="form-employee">
                                        <label>Tanggal Lahir</label>
                                        <input type="text" class="form-control"
                                            value="{{ $profile?->date_of_birth ?? '-' }}" readonly>
                                    </div>
                                    <div class="form-employee">
                                        <label>NIK</label>
                                        <input type="text" class="form-control" value="{{ $profile?->nik ?? '-' }}"
                                            readonly>
                                    </div>
                                </div>
                                <div class="employee-data-wrapper profile-address-layout">
                                    <div class="second-wrapper profile-region-wrapper">
                                        <div class="employee-data profile-region-row">
                                            <div class="form-employee">
                                                <label>Pilih Kecamatan</label>
                                                <input type="text" class="form-control" value="{{ $profile?->sub_district ?? '-' }}" readonly>
                                            </div>
                                            <div class="form-employee">
                                                <label>Pilih Kabupaten</label>
                                                <input type="text" class="form-control" value="{{ $profile?->regency ?? '-' }}" readonly>
                                            </div>
                                            <div class="form-employee">
                                                <label>Pilih Provinsi</label>
                                                <input type="text" class="form-control" value="{{ $profile?->province ?? '-' }}" readonly>
                                            </div>
                                        </div>
                                        <div class="employee-data profile-region-row profile-region-row-contact">
                                            <div class="form-employee">
                                                <label>No Telepon</label>
                                                <input type="text" class="form-control" value="{{ $profile?->phone_number ?? '-' }}" readonly>
                                            </div>
                                            <div class="form-employee">
                                                <label>Foto</label>
                                                <input type="text" class="form-control profile-photo-value" value="{{ \Illuminate\Support\Str::limit($photoFileName, 24) }}" title="{{ $photoFileName }}" readonly>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="employee-data profile-address-wrapper">
                                        <div class="form-employee employee-address" style="padding: 0;">
                                            <label>Alamat</label>
                                            <textarea name="address" id="address" class="form-control" readonly>{{ $profile?->address ?? '-' }}</textarea>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="card">
                            <div class="card-header-leave">
                                <h4>Pendidikan Terakhir</h4>
                            </div>
                            <div class="card-body">
                                <div class="employee-data">
                                    <div class="form-employee">
                                        <label>Jurusan</label>
                                        <input type="text" class="form-control"
                                            value="{{ $education?->major ?? '-' }}" readonly>
                                    </div>
                                    <div class="form-employee">
                                        <label>Instansi</label>
                                        <input type="text" class="form-control"
                                            value="{{ $education?->instance ?? '-' }}" readonly>
                                    </div>
                                    <div class="form-employee">
                                        <label>Tahun Lulus</label>
                                        <input type="text" class="form-control"
                                            value="{{ $education?->graduation_year ?? '-' }}" readonly>
                                    </div>
                                    <div class="form-employee">
                                        <label>File Ijazah</label>
                                        <input type="text" class="form-control" value="{{ $certificateFileName }}"
                                            readonly>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="card">
                            <div class="card-header-leave">
                                <h4>Pengalaman</h4>
                            </div>
                            <div class="card-body">
                                <div class="employee-data">
                                    <div class="form-employee">
                                        <label>Bidang</label>
                                        <input type="text" class="form-control" value="{{ $experience?->field ?? '-' }}"
                                            readonly>
                                    </div>
                                    <div class="form-employee">
                                        <label>Nama Perusahaan</label>
                                        <input type="text" class="form-control"
                                            value="{{ $experience?->company ?? '-' }}" readonly>
                                    </div>
                                    <div class="form-employee">
                                        <label>Tahun</label>
                                        <div class="experience-date">
                                            <input type="text" class="form-control"
                                                value="{{ $experience?->initial_work_year ?? '-' }}" readonly>
                                            <input type="text" class="form-control"
                                                value="{{ $experience?->final_work_year ?? '-' }}" readonly>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="card">
                            <div class="card-header-leave">
                                <h4>Kelengkapan Dokumen</h4>
                            </div>
                            <div class="card-body">
                                <div class="employee-data">
                                    <div class="form-employee">
                                        <label>Nama Dokumen</label>
                                        <input type="text" class="form-control" value="Foto Profil" readonly>
                                    </div>
                                    <div class="form-employee">
                                        <label>Jenis Dokumen</label>
                                        <input type="text" class="form-control" value="Foto" readonly>
                                    </div>
                                    <div class="form-employee">
                                        <label>File</label>
                                        <input type="text" class="form-control" value="{{ $photoFileName }}"
                                            readonly>
                                    </div>
                                </div>
                                <div class="employee-data">
                                    <div class="form-employee">
                                        <label>Nama Dokumen</label>
                                        <input type="text" class="form-control" value="Ijazah Terakhir" readonly>
                                    </div>
                                    <div class="form-employee">
                                        <label>Jenis Dokumen</label>
                                        <input type="text" class="form-control" value="Ijazah" readonly>
                                    </div>
                                    <div class="form-employee">
                                        <label>File</label>
                                        <input type="text" class="form-control" value="{{ $certificateFileName }}"
                                            readonly>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection

