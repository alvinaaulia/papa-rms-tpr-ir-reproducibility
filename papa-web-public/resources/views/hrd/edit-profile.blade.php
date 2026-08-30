@extends('layouts.app-hrd')

@section('title', 'Edit Profil')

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

        $profileName = $profile?->name ?: ($user?->name ?? '');
        $email = $user?->email ?? '';
        $employmentType = $employmentLabels[$employmentTypeKey] ?? '';
        $gender = $genderLabels[$genderKey] ?? '';

        $birthDate = (string) ($profile?->date_of_birth ?? '');
        $birthDateInput = preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthDate) ? $birthDate : '';

        $experienceStart = (string) ($experience?->initial_work_year ?? '');
        $experienceEnd = (string) ($experience?->final_work_year ?? '');
        $experienceStartInput = preg_match('/^\d{4}/', $experienceStart) ? substr($experienceStart, 0, 4) : '';
        $experienceEndInput = preg_match('/^\d{4}/', $experienceEnd) ? substr($experienceEnd, 0, 4) : '';

        $photoPath = (string) ($profile?->photo ?? '');
        $photoUrl = $photoPath !== ''
            ? (\Illuminate\Support\Str::startsWith($photoPath, ['http://', 'https://'])
                ? $photoPath
                : (\Illuminate\Support\Str::startsWith($photoPath, 'storage/')
                    ? asset($photoPath)
                    : asset('storage/' . ltrim($photoPath, '/'))))
            : asset('images/avatar-1.png');
    @endphp

    <form method="POST" action="{{ route('profile-hrd.update') }}" enctype="multipart/form-data">
        @csrf

    <div class="main-content">
        <section class="section">
            <div class="section-header">
                <h1>Edit Profil</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('profile-hrd') }}">Profil</a></div>
                    <div class="breadcrumb-item">Edit Profil</div>
                </div>
            </div>

            <div class="section-body">
                <div class="row">
                    <div class="title-leave" style="padding-left: 20px; margin-bottom: 2rem;">
                        <div class="title-lead">
                            Edit Profilku
                        </div>
                        <div class="sub-lead" style="font-size: 1rem; padding-left: 20px">
                            Edit Data Pribadi Kamu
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
                                <div class="con-edit-icon">
                                    <label for="profileInput" class="edit-icon">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18"
                                            fill="currentColor" class="bi bi-pencil" viewBox="0 0 16 16">
                                            <path
                                                d="M12.146.146a.5.5 0 0 1 .708 0l3 3a.5.5 0 0 1 0 .708l-10 10a.5.5 0 0 1-.168.11l-5 2a.5.5 0 0 1-.65-.65l2-5a.5.5 0 0 1 .11-.168zM11.207 2.5 13.5 4.793 14.793 3.5 12.5 1.207zm1.586 3L10.5 3.207 4 9.707V10h.5a.5.5 0 0 1 .5.5v.5h.5a.5.5 0 0 1 .5.5v.5h.293zm-9.761 5.175-.106.106-1.528 3.821 3.821-1.528.106-.106A.5.5 0 0 1 5 12.5V12h-.5a.5.5 0 0 1-.5-.5V11h-.5a.5.5 0 0 1-.468-.325" />
                                        </svg>
                                    </label>
                                    <input type="file" id="profileInput" accept="image/*" style="display: none">
                                </div>
                                <div class="profile-name">
                                    <h1>{{ $profileName }}</h1>
                                    <p>{{ $email }}</p>
                                </div>
                            </div>
                            <div class="button-edit">
                                <div class="back-profile" style="margin-bottom: 2rem;">
                                    <a href="{{ route('profile-hrd') }}">Kembali</a>
                                </div>
                                <div class="edit-profile" style="margin-bottom: 2rem;">
                                    <button type="submit">Simpan Perubahan</button>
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
                                        <label>NIP*</label>
                                        <input type="text" name="nip" class="form-control" value="{{ $profile?->nip ?? '' }}" readonly>
                                    </div>
                                    <div class="form-employee">
                                        <label>Nama Karyawan*</label>
                                        <input type="text" name="name" class="form-control" value="{{ old('name', $profileName) }}">
                                    </div>
                                    <div class="form-employee">
                                        <label>Email*</label>
                                        <input type="email" name="email" class="form-control" value="{{ old('email', $email) }}">
                                    </div>
                                    <div class="form-employee">
                                        <label>Jenis Karyawan*</label>
                                        @php
                                            $selectedEmployment = old('type_of_employment', $profile?->type_of_employment ?? '');
                                            if (in_array($selectedEmployment, ['online', 'offline'], true)) {
                                                $selectedEmployment = 'tetap';
                                            }
                                            $selectedEmploymentLabel = $employmentLabels[$selectedEmployment] ?? ($employmentType !== '' ? $employmentType : '-');
                                        @endphp
                                        <input type="text" class="form-control" value="{{ $selectedEmploymentLabel }}" readonly>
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
                                        <label>Jenis Kelamin*</label>
                                        <select name="gender" class="select2 form-control">
                                            <option value="">Pilih Jenis Kelamin</option>
                                            <option value="male" @selected(old('gender', $profile?->gender ?? '') === 'male')>Laki-laki</option>
                                            <option value="female" @selected(old('gender', $profile?->gender ?? '') === 'female')>Perempuan</option>
                                        </select>
                                    </div>
                                    <div class="form-employee">
                                        <label>Tempat Lahir*</label>
                                        <input type="text" name="birth_place" class="form-control"
                                            value="{{ $profile?->birth_place ?? '' }}">
                                    </div>
                                    <div class="form-employee">
                                        <label>Tanggal Lahir*</label>
                                        <input type="date" name="date_of_birth" class="form-control" value="{{ old('date_of_birth', $birthDateInput) }}">
                                    </div>
                                    <div class="form-employee">
                                        <label>NIK*</label>
                                        <input type="text" name="nik" class="form-control" value="{{ $profile?->nik ?? '' }}">
                                    </div>
                                    <div class="form-employee">
                                        <label>NPWP</label>
                                        <input type="text" name="npwp_number" class="form-control"
                                            value="{{ $profile?->npwp_number ?? '' }}" readonly>
                                    </div>
                                </div>
                                <div class="employee-data-wrapper profile-address-layout">
                                    <div class="second-wrapper profile-region-wrapper">
                                        <div class="employee-data profile-region-row">
                                            <div class="form-employee">
                                                <label>Pilih Provinsi*</label>
                                                <select id="provinceSelect" name="province" class="select2 form-control">
                                                    <option value="">Pilih Provinsi</option>
                                                </select>
                                            </div>
                                            <div class="form-employee">
                                                <label>Pilih Kabupaten*</label>
                                                <select id="regencySelect" name="regency" class="select2 form-control">
                                                    <option value="">Pilih Kabupaten</option>
                                                </select>
                                            </div>
                                            <div class="form-employee">
                                                <label>Pilih Kecamatan*</label>
                                                <select id="districtSelect" name="sub_district" class="select2 form-control">
                                                    <option value="">Pilih Kecamatan</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="employee-data profile-region-row profile-region-row-contact">
                                            <div class="form-employee">
                                                <label>No Telepon*</label>
                                                <input type="tel" name="phone_number" class="form-control"
                                                    value="{{ old('phone_number', $profile?->phone_number ?? '') }}">
                                            </div>
                                            <div class="form-employee">
                                                <label>Foto*</label>
                                                <input type="file" name="photo" accept="image/*" class="form-control">
                                            </div>
                                        </div>
                                    </div>
                                    <div class="employee-data profile-address-wrapper">
                                        <div class="form-employee employee-address" style="padding: 0;">
                                            <label>Alamat*</label>
                                            <textarea name="address" id="address" class="form-control">{{ old('address', $profile?->address ?? '') }}</textarea>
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
                                        <label>Jurusan*</label>
                                        <input type="text" name="major" class="form-control"
                                            value="{{ $education?->major ?? '' }}">
                                    </div>
                                    <div class="form-employee">
                                        <label>Instansi*</label>
                                        <input type="text" name="instance" class="form-control"
                                            value="{{ $education?->instance ?? '' }}">
                                    </div>
                                    <div class="form-employee">
                                        <label>Tahun Lulus*</label>
                                        <input type="number" name="graduation_year" min="1900" max="2100" step="1" class="form-control"
                                            value="{{ $education?->graduation_year ?? '' }}">
                                    </div>
                                    <div class="form-employee">
                                        <label>File Ijazah*</label>
                                        <input type="file" name="certificate" class="form-control">
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="card">
                            <div id="experiences-container">
                                <div class="card-header-leave">
                                    <h4>Pengalaman</h4>
                                </div>
                                <div class="d-flex"
                                    style="flex-direction: row; padding: 2rem 2.5rem 2rem 1rem; justify-content: right;">
                                    <button type="button" class="btn btn-primary btn-custom" onclick="addExperience()">Tambah
                                        Pengalaman</button>
                                </div>
                                <div class="experience-item">
                                    <div class="card-body">
                                        <div class="employee-data">
                                            <div class="form-employee">
                                                <label>Bidang*</label>
                                                <input type="text" name="field" class="form-control"
                                                    value="{{ $experience?->field ?? '' }}">
                                            </div>
                                            <div class="form-employee">
                                                <label>Nama Perusahaan*</label>
                                                <input type="text" name="company" class="form-control"
                                                    value="{{ $experience?->company ?? '' }}">
                                            </div>
                                            <div class="form-employee">
                                                <label>Tahun*</label>
                                                <div class="experience-date">
                                                    <input type="number" name="initial_work_year" min="1900" max="2100" step="1" class="form-control"
                                                        value="{{ old('initial_work_year', $experienceStartInput) }}">
                                                    <input type="number" name="final_work_year" min="1900" max="2100" step="1" class="form-control"
                                                        value="{{ old('final_work_year', $experienceEndInput) }}">
                                                </div>
                                            </div>
                                        </div>
                                        <div class="d-flex" style="flex-direction: row; padding: 1rem; gap: 2rem;">
                                            <button type="button" class="btn btn-danger btn-custom"
                                                onclick="removeExperience(this)">Hapus</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="card">
                            <div id="document-container">
                                <div class="card-header-leave">
                                    <h4>Kelengkapan Dokumen*</h4>
                                </div>
                                <div class="d-flex"
                                    style="flex-direction: row; padding: 2rem 2.5rem 2rem 1rem; justify-content: right;">
                                    <button type="button" class="btn btn-primary btn-custom" onclick="addDocument()">Tambah
                                        Dokumen</button>
                                </div>
                                <div class="document-item">
                                    <div class="card-body">
                                        <div class="employee-data">
                                            <div class="form-employee">
                                                <label>Nama Dokumen*</label>
                                                <input type="text" class="form-control">
                                            </div>
                                            <div class="form-employee">
                                                <label>Jenis Dokumen*</label>
                                                <select class="select2 form-control">
                                                    <option value="KTP">KTP</option>
                                                    <option value="NIK">SIM</option>
                                                    <option value="Ijazah">Ijazah</option>
                                                </select>
                                            </div>
                                            <div class="form-employee">
                                                <label>Upload*</label>
                                                <input type="file" class="form-control">
                                            </div>
                                        </div>
                                        <div class="d-flex" style="flex-direction: row; padding: 1rem; gap: 2rem;">
                                            <button type="button" class="btn btn-danger btn-custom"
                                                onclick="removeDocument(this)">Hapus</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>

    </form>
@endsection

@push('customScript')
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        const WILAYAH_BASE_URL = 'https://www.emsifa.com/api-wilayah-indonesia/api';
        const selectedProvinceName = @json(old('province', $profile?->province ?? ''));
        const selectedRegencyName = @json(old('regency', $profile?->regency ?? ''));
        const selectedDistrictName = @json(old('sub_district', $profile?->sub_district ?? ''));

        function normalizeText(value) {
            return (value || '').toString().trim().toLowerCase();
        }

        function clearSelect($select, placeholder) {
            $select.empty().append(new Option(placeholder, ''));
            $select.val('');
            $select.trigger('change.select2');
        }

        function getSelectedOptionId($select) {
            return $select.find('option:selected').data('id') || '';
        }

        function populateSelect($select, items, placeholder, selectedName) {
            clearSelect($select, placeholder);

            let selectedId = '';
            items.forEach((item) => {
                const name = item.name || '';
                const option = new Option(name, name, false, false);
                $(option).attr('data-id', item.id);
                $select.append(option);

                if (normalizeText(name) === normalizeText(selectedName)) {
                    selectedId = item.id;
                }
            });

            if (selectedName) {
                $select.val(selectedName);
            } else {
                $select.val('');
            }

            $select.trigger('change.select2');
            return selectedId;
        }

        async function fetchWilayah(path) {
            const response = await fetch(`${WILAYAH_BASE_URL}/${path}`);
            if (!response.ok) {
                throw new Error(`Wilayah API gagal (${response.status})`);
            }

            return response.json();
        }

        async function loadRegionDropdowns() {
            const $provinceSelect = $('#provinceSelect');
            const $regencySelect = $('#regencySelect');
            const $districtSelect = $('#districtSelect');

            if (!$provinceSelect.length || !$regencySelect.length || !$districtSelect.length) {
                return;
            }

            try {
                const provinces = await fetchWilayah('provinces.json');
                const selectedProvinceId = populateSelect(
                    $provinceSelect,
                    provinces,
                    'Pilih Provinsi',
                    selectedProvinceName
                );

                clearSelect($regencySelect, 'Pilih Kabupaten');
                clearSelect($districtSelect, 'Pilih Kecamatan');

                if (selectedProvinceId) {
                    const regencies = await fetchWilayah(`regencies/${selectedProvinceId}.json`);
                    const selectedRegencyId = populateSelect(
                        $regencySelect,
                        regencies,
                        'Pilih Kabupaten',
                        selectedRegencyName
                    );

                    if (selectedRegencyId) {
                        const districts = await fetchWilayah(`districts/${selectedRegencyId}.json`);
                        populateSelect($districtSelect, districts, 'Pilih Kecamatan', selectedDistrictName);
                    }
                }

                $provinceSelect.on('change', async function() {
                    const provinceId = getSelectedOptionId($(this));
                    clearSelect($regencySelect, 'Pilih Kabupaten');
                    clearSelect($districtSelect, 'Pilih Kecamatan');

                    if (!provinceId) {
                        return;
                    }

                    const regencies = await fetchWilayah(`regencies/${provinceId}.json`);
                    populateSelect($regencySelect, regencies, 'Pilih Kabupaten', '');
                });

                $regencySelect.on('change', async function() {
                    const regencyId = getSelectedOptionId($(this));
                    clearSelect($districtSelect, 'Pilih Kecamatan');

                    if (!regencyId) {
                        return;
                    }

                    const districts = await fetchWilayah(`districts/${regencyId}.json`);
                    populateSelect($districtSelect, districts, 'Pilih Kecamatan', '');
                });
            } catch (error) {
                console.error('Gagal memuat dropdown wilayah:', error);

                if (selectedProvinceName) {
                    $provinceSelect.append(new Option(selectedProvinceName, selectedProvinceName, true, true)).trigger('change.select2');
                }
                if (selectedRegencyName) {
                    $regencySelect.append(new Option(selectedRegencyName, selectedRegencyName, true, true)).trigger('change.select2');
                }
                if (selectedDistrictName) {
                    $districtSelect.append(new Option(selectedDistrictName, selectedDistrictName, true, true)).trigger('change.select2');
                }
            }
        }

        function addExperience() {
            const container = document.getElementById('experiences-container');
            const newExperience = document.createElement('div');
            newExperience.className = 'experience-item';
            newExperience.innerHTML = `
                                    <div class="card-body">
                                        <div class="employee-data">
                                            <div class="form-employee">
                                                    <label>Bidang*</label>
                                                    <input type="text" class="form-control">
                                            </div>
                                            <div class="form-employee">
                                                    <label>Nama Perusahaan*</label>
                                                    <input type="text" class="form-control">
                                            </div>
                                            <div class="form-employee">
                                                    <label>Tahun*</label>
                                                    <div class="experience-date">
                                                    <input type="number" min="1900" max="2100" step="1" class="form-control">
                                                    <input type="number" min="1900" max="2100" step="1" class="form-control">
                                                </div>
                                            </div>
                                        </div>
                                        <div class="d-flex" style="flex-direction: row; padding: 1rem; gap: 2rem;">
                                            <button type="button" class="btn btn-danger btn-custom" onclick="removeExperience(this)">Hapus</button>
                                        </div>
                                    </div>
            `;
            container.appendChild(newExperience);
        }

        function removeExperience(button) {
            const experienceItem = button.closest('.experience-item');
            if (experienceItem) {
                experienceItem.remove();
            }
        }

        function addDocument() {
            const container = document.getElementById('document-container');
            const newDocument = document.createElement('div');
            newDocument.className = 'document-item';
            newDocument.innerHTML = `
                                    <div class="card-body">
                                        <div class="employee-data">
                                            <div class="form-employee">
                                                    <label>Nama Dokumen*</label>
                                                    <input type="text" class="form-control">
                                            </div>
                                            <div class="form-employee">
                                                    <label>Jenis Dokumen*</label>
                                                    <select class="select2 form-control">
                                                    <option value="KTP">KTP</option>
                                                    <option value="NIK">SIM</option>
                                                    <option value="Ijazah">Ijazah</option>
                                                </select>
                                            </div>
                                            <div class="form-employee">
                                                    <label>Upload*</label>
                                                    <input type="file" class="form-control">
                                                </div>
                                        </div>
                                        <div class="d-flex" style="flex-direction: row; padding: 1rem; gap: 2rem;">
                                            <button type="button" class="btn btn-danger btn-custom"
                                                onclick="removeDocument(this)">Hapus</button>
                                        </div>
                                    </div>
            `;
            container.appendChild(newDocument);
            $(newDocument).find('.select2').select2();
        }

        function removeDocument(button) {
            const documentItem = button.closest('.document-item');
            if (documentItem) {
                documentItem.remove();
            }
        }

        $(document).ready(function() {
            $('.select2').select2();
            loadRegionDropdowns();

            $(document).on('DOMNodeInserted', function(e) {
                if ($(e.target).find('.select2').length) {
                    $(e.target).find('.select2').select2();
                }
            });
        });
    </script>
@endpush
