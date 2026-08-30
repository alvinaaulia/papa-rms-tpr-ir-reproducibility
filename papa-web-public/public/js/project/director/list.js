class DirectorProjectManagement {
    constructor() {
        this.listUrl = '/api/director/projects';
        this.createUrl = '/api/director/projects';
        this.employeesUrl = '/api/director/employees-for-pm';

        this.tableBody = document.querySelector('.project-management-page table.table-project tbody');
        this.searchInput = document.querySelector('.project-management-page .search-wrapper input, .project-management-page .input-group input[placeholder="Search..."]');
        this.modal = $('#addActivityModal');
        this.editModal = $('#editProjectManagerModal');
        this.form = document.getElementById('projectForm');
        this.editForm = document.getElementById('editProjectManagerForm');
        this.pmSelect = document.getElementById('project_manager');
        this.editPmSelect = document.getElementById('edit_project_manager');
        this.editPmLabel = document.getElementById('edit-pm-project-label');
        this.saveBtn = document.getElementById('btn-save-project');
        this.editSaveBtn = document.getElementById('btn-save-edit-pm');

        if (!this.tableBody) return;

        this.projects = [];
        this.employeesLoaded = false;
        this.editEmployeesLoaded = false;
        this.editingProjectId = null;

        this.init();
    }

    init() {
        this.showLoading();
        this.loadProjects();

        if (this.searchInput) {
            this.searchInput.addEventListener('input', () => this.renderTable());
        }
        if (this.tableBody) this.tableBody.addEventListener('click', (e) => {
            const viewBtn = e.target.closest('.btn-view-project');
            if (viewBtn) {
                e.preventDefault();
                const projectId = viewBtn.getAttribute('data-id');
                if (projectId) window.location.href = `/director/projects/${projectId}/tasks`;
                return;
            }
            const editBtn = e.target.closest('.btn-edit-project');
            if (editBtn) {
                e.preventDefault();
                const projectId = editBtn.getAttribute('data-id');
                const project = this.projects.find(p => String(p.id_project) === String(projectId));
                if (project) this.openEditPmModal(project);
            }
        });

        if (this.modal && this.pmSelect) {
            this.modal.on('show.bs.modal', () => {
                if (!this.employeesLoaded) {
                    this.loadEmployeesForPm(this.pmSelect, '#addActivityModal');
                }
            });
        }

        if (this.editModal && this.editPmSelect) {
            this.editModal.on('show.bs.modal', () => {
                if (!this.editEmployeesLoaded) {
                    this.loadEmployeesForPm(this.editPmSelect, '#editProjectManagerModal', true);
                }
            });
        }

        if (this.saveBtn && this.form) {
            this.saveBtn.addEventListener('click', () => this.handleCreateProject());
        }

        if (this.editSaveBtn) {
            this.editSaveBtn.addEventListener('click', () => this.handleUpdateProjectManager());
        }
    }

    showLoading() {
        this.tableBody.innerHTML = `
            <tr class="text-center project-data">
                <td colspan="7" class="py-4">
                    <div class="d-flex justify-content-center align-items-center">
                        <div class="spinner-border text-primary" role="status"></div>
                        <span class="ml-2">Memuat data proyek...</span>
                    </div>
                </td>
            </tr>
        `;
    }

    showError(message) {
        this.tableBody.innerHTML = `
            <tr class="text-center project-data">
                <td colspan="7" class="py-4 text-danger">
                    ${message}
                </td>
            </tr>
        `;
    }

    formatStatusBadge(status) {
        const s = String(status || '').toLowerCase();
        const doneValues = ['done', 'completed', 'selesai', 'finish', 'finished'];
        const isDone = doneValues.includes(s);
        if (isDone) {
            return `<span class="status-badge-done"><i class="fas fa-check-circle mr-1"></i> Done</span>`;
        }
        return `<span class="status-badge-processing"><i class="fas fa-sync-alt mr-1"></i> Processing</span>`;
    }

    getInitials(name) {
        const n = String(name || '').trim();
        if (!n) return '?';
        const parts = n.split(/\s+/);
        if (parts.length === 1) return parts[0].charAt(0).toUpperCase();
        return (parts[0].charAt(0) + parts[parts.length - 1].charAt(0)).toUpperCase();
    }

    formatMembers(team) {
        if (!Array.isArray(team) || !team.length) {
            return `
                <div class="avatar-stack">
                    <span class="avatar-initial" title="Belum ada anggota">?</span>
                </div>
            `;
        }
        const max = 4;
        const shown = team.slice(0, max);
        const extra = team.length - shown.length;
        let html = '<div class="avatar-stack">';
        shown.forEach(member => {
            const title = this.escapeHtml(member.name || '');
            const initials = this.getInitials(member.name || '');
            html += `<span class="avatar-initial" title="${title}" data-toggle="tooltip">${this.escapeHtml(initials)}</span>`;
        });
        if (extra > 0) {
            html += `<span class="ml-2 small text-muted">+${extra}</span>`;
        }
        html += '</div>';
        return html;
    }

    computeProgress(project) {
        if (typeof project.progress_percent === 'number' && !Number.isNaN(project.progress_percent)) {
            return Math.min(100, Math.max(0, Math.round(project.progress_percent)));
        }
        const tasks = project.tasks || [];
        if (!tasks.length) return 0;
        const done = tasks.filter(t => {
            const s = String(t.status || '').toLowerCase();
            return s === 'done' || s === 'completed';
        }).length;
        return Math.round((done / tasks.length) * 100);
    }

    formatProgressSuffix(progress) {
        if (progress >= 100) {
            return '<i class="fas fa-check-circle progress-done-icon ml-2" aria-hidden="true"></i><span class="sr-only">Selesai</span>';
        }
        return `<span class="ml-2 progress-text">${progress}%</span>`;
    }

    getProjectManagerUserId(project) {
        if (project?.id_project_manager) {
            return String(project.id_project_manager);
        }
        const pmMember = (project?.team || []).find(m => m.is_project_manager);
        return pmMember?.id_user ? String(pmMember.id_user) : null;
    }

    renderTable() {
        const keyword = (this.searchInput?.value || '').toLowerCase().trim();
        const data = this.projects.filter(p => {
            if (!keyword) return true;
            return (
                String(p.name || '').toLowerCase().includes(keyword) ||
                String(p.project_manager || '').toLowerCase().includes(keyword)
            );
        });

        if (!data.length) {
            this.tableBody.innerHTML = `
                <tr class="text-center project-data">
                    <td colspan="7" class="py-4 text-muted">
                        Tidak ada data
                    </td>
                </tr>
            `;
            return;
        }

        const rows = data.map(project => {
            const statusBadge = this.formatStatusBadge(project.status);
            const membersHtml = this.formatMembers(project.team);
            const progress = this.computeProgress(project);
            const progressBarClass = progress >= 100 ? 'bg-success' : 'bg-warning';
            const dateLabel = project.start_date || project.deadline || '-';

            return `
                <tr class="project-data" data-id="${project.id_project}">
                    <td class="font-weight-600">${this.escapeHtml(project.name || '-')}</td>
                    <td>${statusBadge}</td>
                    <td>${this.escapeHtml(project.project_manager || '-')}</td>
                    <td>${membersHtml}</td>
                    <td>${this.escapeHtml(dateLabel || '-')}</td>
                    <td>
                        <div class="d-flex align-items-center">
                            <div class="progress flex-grow-1">
                                <div class="progress-bar ${progressBarClass}" style="width:${progress}%;"></div>
                            </div>
                            ${this.formatProgressSuffix(progress)}
                        </div>
                    </td>
                    <td class="text-right">
                        <div class="project-action-buttons">
                        <button type="button" class="btn-view btn-view-project" data-id="${project.id_project}">
                            <i class="fas fa-eye mr-1"></i> View
                        </button>
                            <button type="button" class="btn-edit-project" data-id="${project.id_project}" title="Ubah Project Manager">
                                <i class="fas fa-pen mr-1"></i> Edit
                            </button>
                        </div>
                    </td>
                </tr>
            `;
        }).join('');

        this.tableBody.innerHTML = rows;

        // Tooltip untuk avatar anggota di halaman direktur
        if (window.$ && typeof window.$.fn.tooltip === 'function') {
            window.$('.avatar-stack .avatar-initial[data-toggle="tooltip"]').tooltip();
        }
    }

    async loadProjects() {
        try {
            this.showLoading();
            const response = await window.fetchWithAuth(this.listUrl, { method: 'GET' });
            if (!response.ok) throw new Error('HTTP error ' + response.status);
            const result = await response.json();
            if (result.status !== 'success') {
                throw new Error(result.message || 'Gagal memuat data proyek');
            }
            this.projects = result.data || [];
            this.renderTable();
        } catch (err) {
            console.error('Error loading projects:', err);
            this.showError('Gagal memuat data proyek.');
        }
    }

    async loadEmployeesForPm(selectEl, modalSelector, forEdit = false) {
        if (!selectEl) return;
        try {
            selectEl.innerHTML = '<option value="">Memuat daftar karyawan...</option>';
            const response = await window.fetchWithAuth(this.employeesUrl, { method: 'GET' });
            if (!response.ok) throw new Error('HTTP error ' + response.status);
            const result = await response.json();
            if (result.status !== 'success') {
                throw new Error(result.message || 'Gagal memuat karyawan');
            }
            const employees = result.data || [];
            selectEl.innerHTML = '<option value="" disabled selected>Pilih karyawan sebagai Project Manager</option>';
            employees.forEach(emp => {
                const opt = document.createElement('option');
                opt.value = emp.id;
                opt.textContent = emp.name + (emp.email ? ' - ' + emp.email : '');
                selectEl.appendChild(opt);
            });
            if (forEdit) {
                this.editEmployeesLoaded = true;
            } else {
            this.employeesLoaded = true;
            }
            const $select = $(selectEl);
            if ($select.data('select2')) {
                $select.select2('destroy');
            }
            $select.select2({
                dropdownParent: $(modalSelector),
                width: '100%',
                placeholder: 'Pilih karyawan sebagai Project Manager',
                allowClear: true,
                minimumResultsForSearch: 0,
                language: { inputTooShort: () => 'Ketik untuk mencari...', noResults: () => 'Tidak ada hasil' }
            });
        } catch (err) {
            console.error('Error load employees-for-pm:', err);
            selectEl.innerHTML = '<option value="">Gagal memuat karyawan</option>';
        }
    }

    async openEditPmModal(project) {
        this.editingProjectId = project.id_project;
        if (this.editPmLabel) {
            this.editPmLabel.textContent = `Proyek: ${project.name || '-'}`;
        }

        const setPmValue = () => {
            const pmId = this.getProjectManagerUserId(project);
            if (this.editPmSelect && pmId) {
                $(this.editPmSelect).val(pmId).trigger('change');
            }
        };

        if (!this.editEmployeesLoaded) {
            await this.loadEmployeesForPm(this.editPmSelect, '#editProjectManagerModal', true);
        }
        setPmValue();
        this.editModal?.modal('show');
    }

    async handleUpdateProjectManager() {
        if (!this.editingProjectId || !this.editPmSelect) return;

        const idProjectManager = this.editPmSelect.value;
        if (!idProjectManager) {
            alert('Pilih Project Manager terlebih dahulu.');
            return;
        }

        try {
            this.editSaveBtn?.setAttribute('disabled', 'disabled');
            const response = await window.fetchWithAuth(
                `${this.listUrl}/${this.editingProjectId}/project-manager`,
                {
                    method: 'PUT',
                    headers: window.getAuthHeaders(),
                    body: JSON.stringify({ id_project_manager: idProjectManager }),
                }
            );
            const result = await response.json().catch(() => ({}));
            if (!response.ok || result.status !== 'success') {
                alert(result.message || 'Gagal memperbarui Project Manager.');
                return;
            }

            this.editModal?.modal('hide');
            this.editingProjectId = null;
            this.loadProjects();
        } catch (err) {
            console.error('Error update project manager:', err);
            alert('Terjadi kesalahan saat memperbarui Project Manager.');
        } finally {
            this.editSaveBtn?.removeAttribute('disabled');
        }
    }

    async handleCreateProject() {
        if (!this.form) return;
        const formData = new FormData(this.form);
        const payload = {
            name: (formData.get('name') || '').toString().trim(),
            description: (formData.get('description') || '').toString().trim(),
            start_date: formData.get('start_date') || null,
            end_date: formData.get('end_date') || null,
            id_project_manager: formData.get('id_project_manager') || null,
        };

        if (!payload.name || !payload.id_project_manager) {
            alert('Nama proyek dan Project Manager wajib diisi.');
            return;
        }

        try {
            this.saveBtn?.setAttribute('disabled', 'disabled');
            const response = await window.fetchWithAuth(this.createUrl, {
                method: 'POST',
                headers: window.getAuthHeaders(),
                body: JSON.stringify(payload),
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok || result.status !== 'success') {
                alert(result.message || 'Gagal menambahkan proyek.');
                return;
            }

            if (this.form) this.form.reset();
            if (this.pmSelect && $(this.pmSelect).data('select2')) {
                $(this.pmSelect).val(null).trigger('change');
            }
            this.modal?.modal('hide');
            this.loadProjects();
        } catch (err) {
            console.error('Error create project:', err);
            alert('Terjadi kesalahan saat menyimpan proyek.');
        } finally {
            this.saveBtn?.removeAttribute('disabled');
        }
    }

    escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }
}

document.addEventListener('DOMContentLoaded', function () {
    new DirectorProjectManagement();
});

