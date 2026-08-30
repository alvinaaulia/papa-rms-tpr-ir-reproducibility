class EmployeeProjectManagement {
    constructor() {
        this.listUrl = '/api/karyawan/projects';
        this.tableBody = document.querySelector('.project-management-page table.table-project tbody');
        this.searchInput = document.querySelector('.project-management-page .input-group input[placeholder="Search..."]');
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
        this.tableBody.addEventListener('click', (e) => {
            const btn = e.target.closest('.btn-view-project');
            if (btn) {
                e.preventDefault();
                const projectId = btn.getAttribute('data-id');
                if (projectId) window.location.href = `/karyawan/projects/${projectId}/tasks`;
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

        // Hanya tampilkan anggota selain Project Manager
        const membersOnly = team.filter(m => !m.is_project_manager);
        if (!membersOnly.length) {
            return `
                <div class="avatar-stack">
                    <span class="avatar-initial" title="Belum ada anggota">?</span>
                </div>
            `;
        }
        const max = 4;
        const shown = membersOnly.slice(0, max);
        const extra = membersOnly.length - shown.length;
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
                    <td colspan="7" class="py-4 text-muted">Tidak ada data</td>
                </tr>
            `;
            return;
        }

        const rows = data.map(project => {
            const statusBadge = this.formatStatusBadge(project.status);
            const membersHtml = this.formatMembers(project.team);
            const progress = this.computeProgress(project);
            const progressClass = this.progressTierClass(progress);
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
                                <div class="progress-bar ${progressClass}" style="width:${progress}%;" role="progressbar" aria-valuenow="${progress}" aria-valuemin="0" aria-valuemax="100"></div>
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
            console.error('Error loading employee projects:', err);
            this.showError('Gagal memuat data proyek.');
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
    new EmployeeProjectManagement();
});

