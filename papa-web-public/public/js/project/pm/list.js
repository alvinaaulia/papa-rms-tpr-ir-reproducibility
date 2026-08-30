class PmProjectManagement {
    constructor() {
        this.listUrl = '/api/pm/projects';
        this.tableBody = document.querySelector('.project-management-page table.table-project tbody');
        this.searchInput = document.querySelector('.project-management-page .input-group input[placeholder="Search..."]');

        // Modal tambah anggota
        this.addMemberBtn = document.getElementById('btn-open-add-member');
        this.memberModal = $('#addMemberModal');
        this.projectSelect = document.getElementById('memberProjectSelect');
        this.memberSearchInput = document.getElementById('memberSearch');
        this.memberList = document.getElementById('memberList');
        this.membersForCurrentProject = [];
        this.currentProjectId = null;

        if (!this.tableBody) return;
        this.projects = [];
        this.init();
    }

    init() {
        this.showLoading();
        this.loadProjects();
        if (this.searchInput) {
            this.searchInput.addEventListener('input', () => this.renderTable());
        }

        if (this.addMemberBtn && this.memberModal) {
            this.addMemberBtn.addEventListener('click', () => {
                if (!this.projects.length) {
                    alert('Belum ada proyek untuk ditambahkan anggotanya.');
                    return;
                }
                this.prepareProjectSelect();
                this.memberModal.modal('show');
            });
        }

        if (this.projectSelect) {
            this.projectSelect.addEventListener('change', () => {
                const projectId = this.projectSelect.value || null;
                this.currentProjectId = projectId;
                if (projectId) {
                    this.loadEmployeesForProject(projectId);
                } else if (this.memberList) {
                    this.memberList.innerHTML = '<div class="text-muted py-3">Pilih proyek terlebih dahulu.</div>';
                }
            });
        }

        if (this.memberSearchInput) {
            this.memberSearchInput.addEventListener('input', () => this.renderMemberList());
        }

        this.tableBody.addEventListener('click', (e) => {
            const btn = e.target.closest('.btn-view-project');
            if (btn) {
                e.preventDefault();
                const projectId = btn.getAttribute('data-id');
                if (projectId) {
                    window.location.href = `/pm/projects/${projectId}/tasks`;
                }
            }
        });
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

    /** 0 abu | 1–25 merah | 26–49 orange | 50–75 kuning | 76–99 biru | 100 hijau — warna di project-management.css */
    progressTierClass(progressPct) {
        const p = Math.min(100, Math.max(0, Number(progressPct) || 0));
        if (p >= 100) return 'project-progress-tier--complete';
        if (p >= 76) return 'project-progress-tier--blue';
        if (p >= 50) return 'project-progress-tier--high';
        if (p >= 26) return 'project-progress-tier--mid';
        if (p >= 1) return 'project-progress-tier--low';
        return 'project-progress-tier--empty';
    }

    formatProgressSuffix(progress) {
        if (progress >= 100) {
            return '<i class="fas fa-check-circle progress-done-icon ml-2" aria-hidden="true"></i><span class="sr-only">Selesai</span>';
        }
        return `<span class="ml-2 progress-text">${progress}%</span>`;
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
            const progressBarClass = this.progressTierClass(progress);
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
                                <div class="progress-bar ${progressBarClass}" style="width:${progress}%;" role="progressbar" aria-valuenow="${progress}" aria-valuemin="0" aria-valuemax="100"></div>
                            </div>
                            ${this.formatProgressSuffix(progress)}
                        </div>
                    </td>
                    <td class="text-right">
                        <button type="button" class="btn-view btn-view-project" data-id="${project.id_project}">
                            <i class="fas fa-eye mr-1"></i> View
                        </button>
                    </td>
                </tr>
            `;
        }).join('');

        this.tableBody.innerHTML = rows;

        // Inisialisasi tooltip Bootstrap untuk avatar anggota
        if (window.$ && typeof window.$.fn.tooltip === 'function') {
            window.$('.avatar-stack .avatar-initial[data-toggle="tooltip"]').tooltip();
        }
    }

    async loadProjects() {
        try {
            this.showLoading();
            const response = await window.fetchWithAuth(this.listUrl, { method: 'GET' });
            if (!response.ok) throw new Error('HTTP ' + response.status);
            const result = await response.json();
            if (result.status !== 'success') throw new Error(result.message || 'Gagal memuat data');
            this.projects = result.data || [];
            this.renderTable();
        } catch (err) {
            console.error('Error loading PM projects:', err);
            this.showError('Gagal memuat data proyek.');
        }
    }

    prepareProjectSelect() {
        if (!this.projectSelect) return;
        const select = this.projectSelect;
        select.innerHTML = '<option value=\"\">Pilih proyek</option>';
        this.projects.forEach(p => {
            const opt = document.createElement('option');
            opt.value = p.id_project;
            opt.textContent = p.name || '-';
            select.appendChild(opt);
        });
        this.currentProjectId = null;
        if (this.memberList) {
            this.memberList.innerHTML = '<div class=\"text-muted py-3\">Pilih proyek untuk melihat daftar karyawan.</div>';
        }
        if (this.memberSearchInput) {
            this.memberSearchInput.value = '';
        }
    }

    async loadEmployeesForProject(projectId) {
        if (!this.memberList || !projectId) return;
        this.memberList.innerHTML = '<div class=\"text-center py-3 text-muted\">Memuat daftar karyawan...</div>';
        try {
            const url = `/api/pm/projects/${projectId}/employees-to-assign`;
            const response = await window.fetchWithAuth(url, { method: 'GET' });
            if (!response.ok) throw new Error('HTTP ' + response.status);
            const result = await response.json();
            if (result.status !== 'success') throw new Error(result.message || 'Gagal memuat karyawan');
            const employees = result.data || [];
            this.membersForCurrentProject = employees.map(e => ({
                id: e.id,
                name: e.name,
                email: e.email,
                role: e.role || '',
                assigned: false,
            }));
            this.renderMemberList();
        } catch (err) {
            console.error('Error load employees-to-assign:', err);
            this.memberList.innerHTML = '<div class=\"text-danger py-3\">Gagal memuat daftar karyawan.</div>';
        }
    }

    renderMemberList() {
        if (!this.memberList) return;
        const keyword = (this.memberSearchInput?.value || '').toLowerCase().trim();
        const data = this.membersForCurrentProject.filter(m => {
            if (!keyword) return true;
            return (
                String(m.name || '').toLowerCase().includes(keyword) ||
                String(m.email || '').toLowerCase().includes(keyword)
            );
        });

        if (!data.length) {
            this.memberList.innerHTML = '<div class=\"text-muted py-3\">Tidak ada karyawan yang dapat ditambahkan.</div>';
            return;
        }

        const rows = data.map(m => {
            const assigned = m.assigned;
            const actionHtml = assigned
                ? '<span class=\"text-success font-weight-600\">Assigned</span>'
                : `<button type=\"button\" class=\"btn btn-sm btn-outline-primary btn-assign-member\" data-id=\"${m.id}\">Assign</button>`;
            const r = String(m.role || '').toLowerCase();
            const roleHint = r.includes('project manager') || r === 'pm'
                ? '<span class=\"badge badge-secondary ml-1 align-middle\" title=\"Boleh juga jadi PM di proyek lain\">PM</span>'
                : '';

            return `
                <div class=\"list-group-item d-flex align-items-center justify-content-between member-item\">
                    <div class=\"d-flex align-items-center\">
                        <div class=\"member-avatar mr-3\">
                            <img src=\"${window.assetAvatar || '/images/avatar-1.png'}\" alt=\"${this.escapeHtml(m.name || '')}\">
                        </div>
                        <div>
                            <div class=\"member-name font-weight-600\">${this.escapeHtml(m.name || '-')}${roleHint}</div>
                            <div class=\"text-muted small\">${this.escapeHtml(m.email || '')}</div>
                        </div>
                    </div>
                    <div class=\"member-action\">
                        ${actionHtml}
                    </div>
                </div>
            `;
        }).join('');

        this.memberList.innerHTML = rows;

        this.memberList.querySelectorAll('.btn-assign-member').forEach(btn => {
            btn.addEventListener('click', () => {
                const userId = btn.getAttribute('data-id');
                this.assignMember(userId);
            });
        });
    }

    async assignMember(userId) {
        if (!this.currentProjectId || !userId) return;
        try {
            const url = `/api/pm/projects/${this.currentProjectId}/members`;
            const payload = { members: [userId] };
            const response = await window.fetchWithAuth(url, {
                method: 'POST',
                headers: window.getAuthHeaders(),
                body: JSON.stringify(payload),
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok || result.status !== 'success') {
                alert(result.message || 'Gagal menambahkan anggota.');
                return;
            }
            const target = this.membersForCurrentProject.find(m => m.id === userId);
            if (target) {
                target.assigned = true;
            }
            this.renderMemberList();
            this.loadProjects();
        } catch (err) {
            console.error('Error assign member:', err);
            alert('Terjadi kesalahan saat menambahkan anggota.');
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
    new PmProjectManagement();
});

