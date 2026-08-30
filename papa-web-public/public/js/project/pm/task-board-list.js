class TaskBoardListPage {
    constructor() {
        this.pageRoot = document.querySelector('.task-management-page');
        if (!this.pageRoot) return;

        this.apiPrefix = this.pageRoot.dataset.apiPrefix || 'pm';
        /** PM & karyawan boleh PATCH status; direktur/HRD hanya lihat */
        this.canUpdateTaskStatus = ['pm', 'karyawan'].includes(this.apiPrefix);
        /** Link daftar proyek (karyawan-PM → /karyawan/projects, PM murni → /pm/projects) */
        this.projectsPageUrl = this.pageRoot.dataset.projectsPageUrl || '/pm/projects';
        this.projectsUrl = this.pageRoot.dataset.projectsUrl || `/api/${this.apiPrefix}/projects`;
        this.employeesUrlTemplate = this.pageRoot.dataset.employeesUrlTemplate || `/api/${this.apiPrefix}/projects/{id}/employees-for-task`;
        this.tasksUrl = `/api/${this.apiPrefix}/tasks`;
        this.optionsUrl = '/api/tasks/options';
        this.statusUpdateUrl = (id) => `/api/${this.apiPrefix}/tasks/${id}/status`;
        this.assignUrl = (id) => `/api/${this.apiPrefix}/tasks/${id}/assign`;
        /** Sama path dengan assign; method DELETE — endpoint ringan khusus lepas penugasan */
        this.unassignUrl = (id) => `/api/${this.apiPrefix}/tasks/${id}/assign`;
        this.updateUrl = (id) => `/api/${this.apiPrefix}/tasks/${id}`;
        this.deleteUrl = (id) => `/api/${this.apiPrefix}/tasks/${id}`;

        this.projects = [];
        this.currentProject = null;
        this.tasksData = { todo: [], progress: [], review: [], done: [] };
        this.options = { weights: [], priorities: [] };

        this.projectSelect = document.getElementById('projectSelect');
        this.btnAddTask = document.getElementById('btnAddTask');
        this.btnAssignMember = document.getElementById('btnAssignMember');
        this.viewTabs = this.pageRoot.querySelectorAll('.task-view-tabs .nav-link');
        this.viewPanels = this.pageRoot.querySelectorAll('[data-view-panel]');
        this.searchInput = document.getElementById('taskSearchInput');

        // Modal assign member (khusus PM)
        this.assignMemberModal = document.getElementById('assignMemberModal');
        this.assignMemberList = document.getElementById('assignMemberList');
        this.assignMemberSearch = document.getElementById('assignMemberSearch');
        /** Modal dipakai ganda: tambah anggota proyek vs assign ke task */
        this.assignModalPurpose = 'project';
        this.assignableMembers = [];
        this.assignTaskMembers = [];
        this._taskBeingAssigned = null;
        this._assignMemberSearchBound = false;

        this.init();
    }

    /**
     * Konfirmasi dalam modal Bootstrap (mengganti window.confirm) untuk hapus penugasan & hapus task.
     * @returns {Promise<boolean>}
     */
    showConfirmModal({ title, message, confirmText = 'Ya', confirmBtnClass = 'btn-primary' }) {
        return new Promise((resolve) => {
            const modalEl = document.getElementById('taskConfirmModal');
            const titleEl = document.getElementById('taskConfirmModalTitle');
            const bodyEl = document.getElementById('taskConfirmModalBody');
            const confirmBtn = document.getElementById('taskConfirmModalConfirmBtn');
            if (!modalEl || !titleEl || !bodyEl || !confirmBtn) {
                resolve(false);
                return;
            }
            let confirmed = false;
            titleEl.textContent = title || 'Konfirmasi';
            bodyEl.textContent = message || '';
            confirmBtn.textContent = confirmText;
            confirmBtn.className = 'btn ' + (confirmBtnClass || 'btn-primary');

            const cleanup = () => {
                confirmBtn.removeEventListener('click', onConfirmClick);
                if (window.$ && typeof window.$.fn.modal === 'function') {
                    window.$(modalEl).off('hidden.bs.modal', onHidden);
                }
            };

            const onHidden = () => {
                cleanup();
                resolve(confirmed);
            };

            const onConfirmClick = () => {
                confirmed = true;
                if (window.$ && typeof window.$.fn.modal === 'function') {
                    window.$(modalEl).modal('hide');
                } else {
                    modalEl.classList.remove('show');
                    onHidden();
                }
            };

            confirmBtn.addEventListener('click', onConfirmClick);
            if (window.$ && typeof window.$.fn.modal === 'function') {
                window.$(modalEl).on('hidden.bs.modal', onHidden);
                window.$(modalEl).modal('show');
            } else {
                modalEl.classList.add('show');
                resolve(false);
            }
        });
    }

    showTaskFlashMessage(message, variant = 'danger') {
        const text = (message || '').toString().trim() || 'Terjadi kesalahan.';
        const root = this.pageRoot || document.body;
        let host = root.querySelector('.task-flash-messages');
        if (!host) {
            host = document.createElement('div');
            host.className = 'task-flash-messages';
            host.setAttribute('aria-live', 'polite');
            root.appendChild(host);
        }
        const safeVariant = ['danger', 'warning', 'info', 'success'].includes(variant) ? variant : 'danger';
        const el = document.createElement('div');
        el.className = `alert alert-${safeVariant} task-flash-item shadow-sm mb-2`;
        el.setAttribute('role', 'alert');
        el.textContent = text;
        host.appendChild(el);
        const remove = () => {
            el.classList.add('task-flash-item--out');
            setTimeout(() => el.remove(), 280);
        };
        setTimeout(remove, 4800);
    }

    notifyReadOnlyStatusChange() {
        this.showTaskFlashMessage(
            'Anda tidak memiliki izin untuk mengubah status task. Halaman ini hanya untuk melihat progress.',
            'warning'
        );
    }

    /**
     * PATCH status task. Direktur/HRD tidak punya endpoint — tampilkan peringatan, jangan panggil API.
     */
    async patchTaskStatus(idTask, newStatus) {
        if (!idTask || !newStatus) return false;
        let status = newStatus;
        if (status === 'in_progress') status = 'progress';

        if (!this.canUpdateTaskStatus) {
            this.notifyReadOnlyStatusChange();
            return false;
        }

        try {
            const res = await window.fetchWithAuth(this.statusUpdateUrl(idTask), {
                method: 'PATCH',
                headers: { 'Content-Type': 'application/json', ...(window.getAuthHeaders ? window.getAuthHeaders() : {}) },
                body: JSON.stringify({ status })
            });
            let json = {};
            try {
                json = await res.json();
            } catch (_) {
                json = {};
            }
            if (!res.ok) {
                const readOnly = res.status === 403 || res.status === 404;
                this.showTaskFlashMessage(
                    json.message || (readOnly
                        ? 'Anda tidak memiliki izin untuk mengubah status task.'
                        : 'Gagal mengubah status'),
                    readOnly ? 'warning' : 'danger'
                );
                return false;
            }
            if (json.status === 'success') return true;
            this.showTaskFlashMessage(json.message || 'Gagal mengubah status', 'warning');
            return false;
        } catch (err) {
            this.showTaskFlashMessage('Gagal mengubah status task');
            return false;
        }
    }

    async init() {
        this.initViewToggle();
        await this.loadOptions();
        const projectIdFromUrl = this.pageRoot.dataset.projectId || '';
        if (projectIdFromUrl) {
            this.loadProjectsAndSelect(projectIdFromUrl);
        } else {
            this.loadProjects();
            this.bindProjectSelect();
        }
        this.bindAddTask();
        this.bindAddTaskModalReset();
        this.bindEditTask();
        this.bindAssignTask();
        this.bindAssignMember();
        this.initAssignMemberSearch();
        this.initSearch();
    }

    /**
     * Satu input #assignMemberSearch: filter berbeda untuk mode proyek vs task.
     */
    initAssignMemberSearch() {
        if (!this.assignMemberSearch || this._assignMemberSearchBound) return;
        this._assignMemberSearchBound = true;
        this.assignMemberSearch.addEventListener('input', () => {
            if (this.assignModalPurpose === 'task') {
                this.renderTaskAssignMemberList();
            } else {
                this.renderAssignableMembers();
            }
        });
    }

    setAssignMemberModalHint(text) {
        if (!this.assignMemberModal) return;
        const hint = this.assignMemberModal.querySelector('.modal-body > p.text-muted');
        if (hint) hint.textContent = text;
    }

    getTaskById(idTask) {
        if (!idTask) return null;
        for (const status of ['todo', 'progress', 'review', 'done']) {
            const t = (this.tasksData[status] || []).find(x => String(x.id_task) === String(idTask));
            if (t) return t;
        }
        return null;
    }

    initEditDeleteHandlers() {
        if (this.apiPrefix !== 'pm') return;
        if (this._editDeleteBound) return;
        this._editDeleteBound = true;
        this.pageRoot.addEventListener('click', (e) => {
            const bugBtn = e.target.closest('.btn-create-bug-task');
            if (bugBtn) {
                e.preventDefault();
                const tid = bugBtn.dataset?.idTask;
                const task = tid ? this.getTaskById(tid) : null;
                if (task) this.openAddBugModal(task);
                return;
            }
            const editBtn = e.target.closest('.btn-edit-task');
            const deleteBtn = e.target.closest('.btn-delete-task');
            const unassignBtn = e.target.closest('.btn-unassign-task');
            const idTask = editBtn?.dataset?.idTask || deleteBtn?.dataset?.idTask || unassignBtn?.dataset?.idTask;
            if (editBtn && idTask) {
                e.preventDefault();
                const task = this.getTaskById(idTask);
                if (task) this.openEditModal(task);
            }
            if (deleteBtn && idTask) {
                e.preventDefault();
                this.deleteTask(idTask);
            }
            if (unassignBtn && idTask) {
                e.preventDefault();
                this.unassignTask(idTask);
            }
        });
    }

    async openEditModal(task) {
        document.getElementById('editTaskId').value = task.id_task || '';
        document.getElementById('editTaskName').value = task.name || '';
        document.getElementById('editTaskDesc').value = task.description || '';
        document.getElementById('editTaskDeadline').value = task.deadline ? task.deadline.split(' ')[0] : '';

        const taskWeightId = task.id_weight || task.weight?.id || task.weight?.id_weight;
        const taskPriorityId = task.id_priority || task.priority?.id || task.priority?.id_priority;

        const loaded = await this.ensureOptionsLoaded();
        if (!loaded) {
            alert('Gagal memuat daftar bobot dan prioritas. Muat ulang halaman.');
            return;
        }

        this.populateWeightPrioritySelects('editTaskWeight', 'editTaskPriority', taskWeightId, taskPriorityId);

        const w = document.getElementById('editTaskWeight');
        const p = document.getElementById('editTaskPriority');
        if (w) w.disabled = !!task.is_bug;
        if (p) p.disabled = !!task.is_bug;

        const modal = document.getElementById('editTaskModal');
        if (window.$ && typeof window.$.fn.modal === 'function') {
            window.$(modal).modal('show');
        } else {
            modal?.classList.add('show');
        }
    }

    bindEditTask() {
        const btn = document.getElementById('btnSubmitEditTask');
        if (!btn) return;
        btn.addEventListener('click', () => this.submitEditTask());
    }

    bindAssignTask() {
        if (this.apiPrefix !== 'pm') return;
        if (this._assignTaskBound) return;
        this._assignTaskBound = true;
        this.pageRoot.addEventListener('click', (e) => {
            const btn = e.target.closest('.btn-assign-task');
            if (!btn) return;
            e.preventDefault();
            const idTask = btn.dataset.idTask;
            const task = this.getTaskById(idTask);
            if (!this.currentProject || !task) {
                alert('Task atau proyek tidak ditemukan.');
                return;
            }
            this.openAssignTaskModal(task);
        });
    }

    async openAssignTaskModal(task) {
        if (!this.assignMemberModal || !this.assignMemberList) {
            alert('Modal assign member tidak tersedia.');
            return;
        }
        this.assignModalPurpose = 'task';
        this._taskBeingAssigned = task;
        this.assignTaskMembers = [];
        if (this.assignMemberSearch) {
            this.assignMemberSearch.value = '';
        }
        this.setAssignMemberModalHint('Pilih anggota tim proyek untuk ditugaskan ke task ini. Gunakan kotak cari untuk menyaring nama atau email.');

        const titleEl = document.getElementById('assignMemberModalTitle');
        if (titleEl) {
            titleEl.textContent = 'Assign Member ke Task';
        }
        // info kecil tentang task yang sedang di-assign
        const infoId = 'assignTaskInfo';
        let infoEl = this.assignMemberModal.querySelector(`#${infoId}`);
        if (!infoEl) {
            infoEl = document.createElement('div');
            infoEl.id = infoId;
            infoEl.className = 'text-muted small mb-2';
            const header = this.assignMemberModal.querySelector('.modal-body');
            if (header) header.insertBefore(infoEl, header.firstChild.nextSibling);
        }
        infoEl.textContent = `Task: ${task.name || '-'}`;

        this.assignMemberList.innerHTML = '<div class="text-center py-3 text-muted">Memuat daftar karyawan...</div>';
        try {
            const url = this.employeesUrlTemplate.replace('{id}', this.currentProject.id_project);
            const res = await window.fetchWithAuth(url, { method: 'GET' });
            const json = await res.json();
            const list = (json.data || []);
            this.assignTaskMembers = list;
            this.renderTaskAssignMemberList();
        } catch (err) {
            console.error('Error load employees for task assign:', err);
            this.assignMemberList.innerHTML = '<div class="text-danger py-3">Gagal memuat daftar karyawan.</div>';
        }

        if (window.$ && typeof window.$.fn.modal === 'function') {
            window.$(this.assignMemberModal).modal('show');
        } else {
            this.assignMemberModal.classList.add('show');
        }
    }

    /**
     * Render + filter daftar karyawan untuk assign ke task (modal purpose = task).
     */
    renderTaskAssignMemberList() {
        if (!this.assignMemberList || this.assignModalPurpose !== 'task' || !this._taskBeingAssigned) return;

        const task = this._taskBeingAssigned;
        const keyword = (this.assignMemberSearch?.value || '').toLowerCase().trim();
        const list = (this.assignTaskMembers || []).filter(u => {
            if (!keyword) return true;
            return (
                String(u.name || '').toLowerCase().includes(keyword) ||
                String(u.email || '').toLowerCase().includes(keyword)
            );
        });

        if (!list.length) {
            const emptyMsg = (this.assignTaskMembers || []).length
                ? 'Tidak ada karyawan yang cocok dengan pencarian.'
                : 'Tidak ada karyawan yang dapat di-assign ke task ini.';
            this.assignMemberList.innerHTML = `<div class="text-muted py-3">${emptyMsg}</div>`;
            return;
        }

        this.assignMemberList.innerHTML = list.map(u => {
            const pmBadge = u.is_project_manager
                ? '<span class="badge badge-warning ml-1 align-middle" title="Project manager proyek ini">PM proyek</span>'
                : '';
            return `
            <div class="list-group-item d-flex align-items-center justify-content-between member-item">
                <div class="d-flex align-items-center">
                    <div class="member-avatar mr-3">
                        <img src="${window.assetAvatar || '/images/avatar-1.png'}" alt="${this.escapeHtml(u.name || '')}">
                    </div>
                    <div>
                        <div class="member-name font-weight-600">${this.escapeHtml(u.name || '-')}${pmBadge}</div>
                        <div class="text-muted small">${this.escapeHtml(u.email || '')}</div>
                    </div>
                </div>
                <div class="member-action">
                    <button type="button" class="btn btn-sm btn-outline-primary btn-assign-to-task" data-user-id="${u.id}">Assign</button>
                </div>
            </div>
        `;
        }).join('');

        this.assignMemberList.querySelectorAll('.btn-assign-to-task').forEach(btn => {
            btn.addEventListener('click', () => {
                const userId = btn.getAttribute('data-user-id');
                this.assignTaskToUser(task.id_task, userId);
            });
        });
    }

    async assignTaskToUser(idTask, userId) {
        if (!idTask || !userId) return;
        try {
            const res = await window.fetchWithAuth(this.assignUrl(idTask), {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json', ...(window.getAuthHeaders ? window.getAuthHeaders() : {}) },
                body: JSON.stringify({ id_user: userId })
            });
            const json = await res.json();
            if (json.status === 'success') {
                if (window.$ && typeof window.$.fn.modal === 'function') {
                    window.$(this.assignMemberModal).modal('hide');
                } else {
                    this.assignMemberModal.classList.remove('show');
                }
                if (this.currentProject) this.loadTasks(this.currentProject.id_project);
            } else {
                alert(json.message || 'Gagal meng-assign task');
            }
        } catch (err) {
            console.error('Error assign task:', err);
            alert('Terjadi kesalahan saat meng-assign task.');
        }
    }

    async unassignTask(idTask) {
        if (!idTask) return;
        const ok = await this.showConfirmModal({
            title: 'Hapus penugasan',
            message: 'Anggota yang ditugaskan akan dilepas dari task ini. Lanjutkan?',
            confirmText: 'Hapus penugasan',
            confirmBtnClass: 'btn-warning text-dark font-weight-600'
        });
        if (!ok) return;
        try {
            const res = await window.fetchWithAuth(this.unassignUrl(idTask), {
                method: 'DELETE',
                headers: window.getAuthHeaders ? window.getAuthHeaders() : {}
            });
            const json = await res.json();
            if (json.status === 'success') {
                if (this.currentProject) this.loadTasks(this.currentProject.id_project);
            } else {
                alert(json.message || 'Gagal menghapus karyawan dari task');
            }
        } catch (err) {
            console.error('Error unassign task:', err);
            alert('Terjadi kesalahan saat menghapus karyawan dari task.');
        }
    }

    async submitEditTask() {
        const idTask = document.getElementById('editTaskId')?.value;
        const name = document.getElementById('editTaskName')?.value?.trim();
        const description = document.getElementById('editTaskDesc')?.value?.trim() || '';
        const idWeight = document.getElementById('editTaskWeight')?.value;
        const idPriority = document.getElementById('editTaskPriority')?.value;
        const deadline = document.getElementById('editTaskDeadline')?.value || null;

        if (!idTask || !name || !idWeight || !idPriority) {
            alert('Nama task, bobot, dan prioritas wajib diisi.');
            return;
        }

        const btn = document.getElementById('btnSubmitEditTask');
        const originalHtml = btn?.innerHTML || '';

        try {
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm mr-1"></span> Menyimpan...';
            }

            const res = await window.fetchWithAuth(this.updateUrl(idTask), {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json', ...(window.getAuthHeaders ? window.getAuthHeaders() : {}) },
                body: JSON.stringify({ name, description, id_weight: idWeight, id_priority: idPriority, deadline: deadline || null })
            });
            const json = await res.json();
            if (json.status === 'success') {
                if (window.$ && typeof window.$.fn.modal === 'function') window.$('#editTaskModal').modal('hide');
                else document.getElementById('editTaskModal')?.classList.remove('show');
                if (this.currentProject) this.loadTasks(this.currentProject.id_project);
            } else {
                alert(json.message || 'Gagal mengubah task');
            }
        } catch (err) {
            alert('Gagal mengubah task');
        } finally {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = originalHtml;
            }
        }
    }

    async deleteTask(idTask) {
        const ok = await this.showConfirmModal({
            title: 'Hapus task',
            message: 'Task akan dihapus permanen dan tidak dapat dikembalikan. Lanjutkan?',
            confirmText: 'Hapus task',
            confirmBtnClass: 'btn-danger'
        });
        if (!ok) return;
        try {
            const res = await window.fetchWithAuth(this.deleteUrl(idTask), {
                method: 'DELETE',
                headers: window.getAuthHeaders ? window.getAuthHeaders() : {}
            });
            const json = await res.json();
            if (json.status === 'success') {
                if (this.currentProject) this.loadTasks(this.currentProject.id_project);
            } else {
                alert(json.message || 'Gagal menghapus task');
            }
        } catch (err) {
            alert('Gagal menghapus task');
        }
    }

    initInlineNameEdit() {
        if (this.apiPrefix !== 'pm') return;
        if (this._inlineNameEditBound) return;
        this._inlineNameEditBound = true;
        this.pageRoot.addEventListener('click', (e) => {
            const pencil = e.target.closest('.task-name-edit-pencil');
            if (!pencil) return;
            e.preventDefault();
            e.stopPropagation();
            const idTask = pencil.dataset?.idTask;
            const wrapper = pencil.closest('.task-name-wrapper');
            const textSpan = wrapper?.querySelector('.task-name-text');
            if (!idTask || !wrapper || !textSpan) return;

            const currentName = textSpan.textContent || '';
            const input = document.createElement('input');
            input.type = 'text';
            input.className = 'form-control form-control-sm';
            input.value = currentName;
            input.style.minWidth = '120px';

            const save = () => {
                const newName = input.value.trim();
                if (newName && newName !== currentName) {
                    this.saveTaskName(idTask, newName);
                }
                textSpan.textContent = (input.value.trim() || currentName);
                textSpan.style.display = '';
                pencil.style.display = '';
                input.remove();
            };

            input.addEventListener('blur', save);
            input.addEventListener('keydown', (ev) => {
                if (ev.key === 'Enter') {
                    ev.preventDefault();
                    input.blur();
                }
                if (ev.key === 'Escape') {
                    textSpan.textContent = currentName;
                    textSpan.style.display = '';
                    pencil.style.display = '';
                    input.remove();
                    input.blur();
                }
            });

            textSpan.style.display = 'none';
            pencil.style.display = 'none';
            wrapper.appendChild(input);
            input.focus();
        });
    }

    async saveTaskName(idTask, newName) {
        try {
            const res = await window.fetchWithAuth(this.updateUrl(idTask), {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json', ...(window.getAuthHeaders ? window.getAuthHeaders() : {}) },
                body: JSON.stringify({ name: newName })
            });
            const json = await res.json();
            if (json.status !== 'success') {
                alert(json.message || 'Gagal mengubah nama task');
            }
            if (this.currentProject) this.loadTasks(this.currentProject.id_project);
        } catch (err) {
            alert('Gagal mengubah nama task');
        }
    }

    async loadProjectsAndSelect(projectId) {
        try {
            const res = await window.fetchWithAuth(this.projectsUrl, { method: 'GET' });
            const json = await res.json();
            if (json.status !== 'success') throw new Error(json.message || 'Gagal memuat proyek');
            this.projects = json.data || [];
            this.currentProject = this.projects.find(p => p.id_project === projectId) || null;
            const projectNameEl = document.getElementById('projectNameDisplay');
            const projectSelect = document.getElementById('projectSelect');
            if (this.currentProject) {
                if (projectNameEl) {
                    projectNameEl.textContent = this.currentProject.name || '-';
                    projectNameEl.style.display = '';
                }
                if (projectSelect) projectSelect.style.display = 'none';
                this.updateHeader();
                this.loadTasks(projectId);
            } else {
                if (projectNameEl) projectNameEl.textContent = 'Proyek tidak ditemukan';
                if (projectNameEl) projectNameEl.style.display = '';
                if (projectSelect) projectSelect.style.display = 'none';
            }
        } catch (err) {
            console.error('Load project:', err);
        }
    }

    initViewToggle() {
        if (!this.viewTabs.length || !this.viewPanels.length) return;
        this.viewTabs.forEach(tab => {
            tab.addEventListener('click', (e) => {
                e.preventDefault();
                const targetView = tab.getAttribute('data-view');
                if (!targetView) return;
                this.viewTabs.forEach(t => t.classList.remove('active'));
                tab.classList.add('active');
                this.viewPanels.forEach(panel => {
                    panel.classList.toggle('d-none', panel.getAttribute('data-view-panel') !== targetView);
                });
            });
        });
    }

    async loadProjects() {
        try {
            const res = await window.fetchWithAuth(this.projectsUrl, { method: 'GET' });
            const json = await res.json();
            if (json.status !== 'success') throw new Error(json.message || 'Gagal memuat proyek');
            this.projects = json.data || [];
            this.renderProjectSelect();
        } catch (err) {
            console.error('Load projects:', err);
        }
    }

    renderProjectSelect() {
        if (!this.projectSelect) return;
        const val = this.projectSelect.value;
        this.projectSelect.innerHTML = '<option value="">Pilih Proyek</option>' +
            this.projects.map(p => `<option value="${p.id_project}">${this.escapeHtml(p.name || '-')}</option>`).join('');
        if (val) this.projectSelect.value = val;
    }

    async loadOptions() {
        try {
            const res = await window.fetchWithAuth(this.optionsUrl, { method: 'GET' });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const json = await res.json();
            if (json.status === 'success' && json.data) {
                this.options = {
                    weights: json.data.weights || [],
                    priorities: json.data.priorities || [],
                };
                return true;
            }
            throw new Error(json.message || 'Gagal memuat opsi bobot/prioritas');
        } catch (err) {
            console.error('Load options:', err);
            this.options = { weights: [], priorities: [] };
            return false;
        }
    }

    async ensureOptionsLoaded() {
        const hasOptions =
            (this.options.weights && this.options.weights.length > 0) &&
            (this.options.priorities && this.options.priorities.length > 0);
        if (hasOptions) return true;
        return this.loadOptions();
    }

    populateWeightPrioritySelects(weightSelectId, prioritySelectId, selectedWeightId, selectedPriorityId) {
        const w = document.getElementById(weightSelectId);
        const p = document.getElementById(prioritySelectId);
        const weights = this.options.weights || [];
        const priorities = this.options.priorities || [];

        if (w) {
            w.innerHTML = '<option value="">Pilih bobot</option>' +
                weights.map(ww => {
                    const v = ww.id_weight || ww.id;
                    const sel = selectedWeightId && String(selectedWeightId) === String(v) ? ' selected' : '';
                    return `<option value="${v}"${sel}>${this.escapeHtml(ww.name)}</option>`;
                }).join('');
            w.disabled = weights.length === 0;
        }
        if (p) {
            p.innerHTML = '<option value="">Pilih prioritas</option>' +
                priorities.map(pp => {
                    const v = pp.id_priority || pp.id;
                    const sel = selectedPriorityId && String(selectedPriorityId) === String(v) ? ' selected' : '';
                    return `<option value="${v}"${sel}>${this.escapeHtml(pp.name)}</option>`;
                }).join('');
            p.disabled = priorities.length === 0;
        }
    }

    bindProjectSelect() {
        if (!this.projectSelect) return;
        this.projectSelect.addEventListener('change', () => {
            const id = this.projectSelect.value;
            this.currentProject = this.projects.find(p => p.id_project === id) || null;
            this.updateHeader();
            if (id) this.loadTasks(id);
            else this.clearTasks();
        });
    }

    updateHeader() {
        const sub = document.getElementById('projectSubtitle');
        const statusText = document.getElementById('projectStatusText');
        const statusBadge = document.getElementById('projectStatusBadge');
        const avatars = document.getElementById('assignedAvatars');
        const btnAdd = document.getElementById('btnAddTask');
        const btnAssign = document.getElementById('btnAssignMember');
        const canManage = this.apiPrefix === 'pm';

        if (this.currentProject) {
            if (sub) sub.textContent = this.currentProject.description || 'Kelola task proyek';
            if (statusText) statusText.textContent = this.currentProject.status || 'On Track';
            if (statusBadge) statusBadge.style.display = '';
            if (avatars) {
                const team = this.currentProject.team || [];
                if (!team.length) {
                    avatars.innerHTML = '<span class="text-muted small">Belum ada anggota</span>';
                } else {
                    const html = team.slice(0, 4).map(m => {
                        const name = this.escapeHtml(m.name || '');
                        const initials = this.assigneeInitials({ name: m.name || '' });
                        return `<span class="avatar-initial" title="${name}" data-toggle="tooltip">${this.escapeHtml(initials)}</span>`;
                    }).join('');
                    avatars.innerHTML = `<div class="avatar-stack">${html}</div>`;
                    if (window.$ && typeof window.$.fn.tooltip === 'function') {
                        window.$('#assignedAvatars .avatar-initial[data-toggle="tooltip"]').tooltip();
                    }
                }
            }
            if (btnAdd) btnAdd.style.display = canManage ? '' : 'none';
            if (btnAssign) {
                btnAssign.style.display = canManage ? '' : 'none';
                btnAssign.href = this.projectsPageUrl;
            }
        } else {
            if (sub) sub.textContent = this.pageRoot.dataset.subtitleEmpty || 'Pilih proyek untuk melihat dan mengelola task';
            if (statusText) statusText.textContent = '-';
            if (statusBadge) statusBadge.style.display = 'none';
            if (avatars) avatars.innerHTML = '';
            if (btnAdd) btnAdd.style.display = 'none';
            if (btnAssign) btnAssign.style.display = 'none';
        }
    }

    async loadTasks(projectId) {
        try {
            const url = `${this.tasksUrl}?id_project=${encodeURIComponent(projectId)}`;
            const res = await window.fetchWithAuth(url, { method: 'GET' });
            const json = await res.json();
            if (json.status !== 'success') throw new Error(json.message || 'Gagal memuat task');
            const data = json.data || {};
            this.tasksData = {
                todo: data.todo || [],
                progress: data.progress || [],
                review: data.review || [],
                done: data.done || []
            };
            this.renderBoard();
            this.renderList();
        } catch (err) {
            console.error('Load tasks:', err);
            this.clearTasks();
        }
    }

    clearTasks() {
        this.tasksData = { todo: [], progress: [], review: [], done: [] };
        this.renderBoard();
        this.renderList();
    }

    priorityBadgeClass(taskOrName) {
        if (taskOrName && typeof taskOrName === 'object' && taskOrName.is_bug) {
            return 'task-badge-bug';
        }
        const name = typeof taskOrName === 'string' ? taskOrName : (taskOrName?.priority?.name || '');
        const n = (name || '').toLowerCase();
        if (n.includes('high')) return 'task-badge-high';
        if (n.includes('medium')) return 'task-badge-medium';
        if (n.includes('low')) return 'task-badge-low';
        if (n.includes('completed') || n.includes('done')) return 'task-badge-success';
        return 'task-badge-low';
    }

    assigneeInitials(employee) {
        const name = employee?.name || '';
        if (!name) return '?';
        const parts = name.trim().split(/\s+/);
        if (parts.length === 1) return parts[0].charAt(0).toUpperCase();
        return (parts[0].charAt(0) + parts[parts.length - 1].charAt(0)).toUpperCase();
    }

    renderBoard() {
        // Map status API -> key di DOM (blade pakai "in_progress")
        const statusKeys = [
            { api: 'todo', ui: 'todo' },
            { api: 'progress', ui: 'in_progress' },
            { api: 'review', ui: 'review' },
            { api: 'done', ui: 'done' },
        ];
        statusKeys.forEach(({ api, ui }) => {
            const zone = this.pageRoot.querySelector(`.task-dropzone[data-column="${ui}"]`);
            const countEl = this.pageRoot.querySelector(`[data-count="${ui}"]`);
            if (!zone) return;
            const tasks = this.tasksData[api] || [];
            if (countEl) countEl.textContent = tasks.length;

            zone.innerHTML = tasks.map(t => this.cardHtml(t)).join('');
            const dragEnabled = this.canUpdateTaskStatus ? 'true' : 'false';
            zone.querySelectorAll('.task-card').forEach(card => {
                card.setAttribute('draggable', dragEnabled);
                card.dataset.idTask = card.closest('.task-card')?.dataset?.idTask;
            });
        });
        this.initBoardDragAndDrop();
        this.initEditDeleteHandlers();
    }

    cardHtml(t) {
        const badgeClass = this.priorityBadgeClass(t);
        const hasAssignee = !!t.employee?.name;
        const initials = hasAssignee ? this.assigneeInitials(t.employee) : '?';
        const badgeLabel = t.is_bug ? 'Bug' : (t.status === 'done' ? 'Completed' : (t.priority?.name || 'Low'));
        const assignOrUnassignBoard = this.apiPrefix === 'pm'
            ? (hasAssignee
                ? `<button type="button" class="btn btn-link btn-xs p-0 ml-1 btn-unassign-task task-board-unassign-link" data-id-task="${t.id_task}">Unassign</button>`
                : `<button type="button" class="btn btn-link btn-xs p-0 ml-1 text-primary btn-assign-task" data-id-task="${t.id_task}">Assign</button>`)
            : '';
        const bugMenuItem = !t.is_bug
            ? `<button type="button" class="dropdown-item btn-create-bug-task" data-id-task="${t.id_task}"><i class="fas fa-bug mr-2"></i> Buat task bug</button>`
            : '';
        const actionBtns = this.apiPrefix === 'pm'
            ? `<div class="task-card-dropdown dropdown">
                    <button type="button" class="btn btn-link btn-xs p-0 text-muted task-card-menu-trigger" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false" title="Menu"><i class="fas fa-ellipsis-v"></i></button>
                    <div class="dropdown-menu dropdown-menu-right">
                        ${bugMenuItem}
                        <button type="button" class="dropdown-item btn-edit-task" data-id-task="${t.id_task}"><i class="fas fa-pencil-alt mr-2"></i> Edit</button>
                        <button type="button" class="dropdown-item btn-delete-task text-danger" data-id-task="${t.id_task}"><i class="fas fa-trash-alt mr-2"></i> Hapus task</button>
                    </div>
                </div>`
            : '';
        return `
            <div class="task-card" draggable="${this.canUpdateTaskStatus ? 'true' : 'false'}" data-id-task="${t.id_task}">
                <div class="task-card-header">
                    <span class="task-badge ${badgeClass}">${this.escapeHtml(badgeLabel)}</span>
                    ${actionBtns}
                </div>
                <h5 class="task-card-title">${this.escapeHtml(t.name || '-')}</h5>
                <p class="task-card-description">${this.escapeHtml((t.description || '').slice(0, 80))}${(t.description || '').length > 80 ? '...' : ''}</p>
                <div class="task-card-footer">
                    <div class="task-card-meta">
                        <span class="task-assignee-avatar ${hasAssignee ? '' : 'task-assignee-avatar-unassigned'}"
                              title="${this.escapeHtml(t.employee?.name || 'Belum di-assign')}">
                            ${this.escapeHtml(initials)}
                        </span>
                        ${assignOrUnassignBoard}
                        ${t.deadline ? `<span class="mx-1">•</span> ${t.deadline}` : ''}
                    </div>
                </div>
            </div>
        `;
    }

    renderList() {
        const statusKeys = [
            { api: 'todo', ui: 'todo' },
            { api: 'progress', ui: 'in_progress' },
            { api: 'review', ui: 'review' },
            { api: 'done', ui: 'done' },
        ];
        statusKeys.forEach(({ api, ui }) => {
            const tbody = this.pageRoot.querySelector(`.task-table[data-list-group="${ui}"] tbody.task-list-body`);
            if (!tbody) return;
            const tasks = this.tasksData[api] || [];
            tbody.innerHTML = tasks.map(t => this.rowHtml(t)).join('');
            const dragEnabled = this.canUpdateTaskStatus ? 'true' : 'false';
            tbody.querySelectorAll('.task-row').forEach(row => row.setAttribute('draggable', dragEnabled));
        });
        this.initListDragAndDrop();
        this.initEditDeleteHandlers();
        this.initInlineNameEdit();
    }

    rowHtml(t) {
        const badgeClass = this.priorityBadgeClass(t);
        const hasAssignee = !!t.employee?.name;
        const initials = hasAssignee ? this.assigneeInitials(t.employee) : '?';
        const nameCell = this.apiPrefix === 'pm'
            ? `<td class="task-name-cell align-middle">
                <div class="d-flex align-items-center task-name-wrapper">
                    <span class="task-name-text">${this.escapeHtml(t.name || '-')}</span>
                    <button type="button" class="btn btn-link btn-xs p-0 ml-1 text-muted task-name-edit-pencil" data-id-task="${t.id_task}" title="Edit nama"><i class="fas fa-pencil-alt"></i></button>
                </div>
               </td>`
            : `<td>${this.escapeHtml(t.name || '-')}</td>`;
        const unassignListBtn = this.apiPrefix === 'pm' && hasAssignee
            ? `<button type="button" class="btn btn-link btn-xs p-0 ml-1 btn-unassign-task task-unassign-list-btn" data-id-task="${t.id_task}" title="Hapus penugasan"><i class="fas fa-user-times"></i></button>`
            : '';
        const bugActionBtn = this.apiPrefix === 'pm' && !t.is_bug
            ? `<button type="button" class="btn btn-link btn-xs p-0 text-warning btn-create-bug-task mr-1" data-id-task="${t.id_task}" title="Buat task bug"><i class="fas fa-bug"></i></button>`
            : '';
        const actionCell = this.apiPrefix === 'pm'
            ? `<td class="task-row-actions-cell align-middle text-right">
                <span class="task-row-actions">
                    ${bugActionBtn}
                    <button type="button" class="btn btn-link btn-xs p-0 text-muted btn-edit-task" data-id-task="${t.id_task}" title="Edit"><i class="fas fa-pencil-alt"></i></button>
                    ${unassignListBtn}
                    <button type="button" class="btn btn-link btn-xs p-0 text-danger ml-1 btn-delete-task" data-id-task="${t.id_task}" title="Hapus task"><i class="fas fa-trash-alt"></i></button>
                </span>
               </td>`
            : '<td></td>';
        const assigneeCell = this.apiPrefix === 'pm'
            ? (hasAssignee
                ? `<td class="align-middle">
                    <span class="task-assignee">
                        <span class="task-assignee-avatar"
                              title="${this.escapeHtml(t.employee?.name || '')}">
                            ${this.escapeHtml(initials)}
                        </span>
                    </span>
                </td>`
                : `<td class="align-middle">
                    <span class="task-assignee">
                        <button type="button" class="task-list-assign-circle btn-assign-task" data-id-task="${t.id_task}" title="Assign anggota ke task ini"><i class="fas fa-user-plus" aria-hidden="true"></i></button>
                    </span>
                </td>`)
            : `<td>
                    <span class="task-assignee">
                        <span class="task-assignee-avatar ${hasAssignee ? '' : 'task-assignee-avatar-unassigned'}"
                              title="${this.escapeHtml(t.employee?.name || 'Belum di-assign')}">
                            ${this.escapeHtml(initials)}
                        </span>
                    </span>
                </td>`;
        return `
            <tr class="task-row" draggable="${this.canUpdateTaskStatus ? 'true' : 'false'}" data-id-task="${t.id_task}">
                <td class="drag-handle-cell"><span class="drag-handle"><i class="fas fa-grip-vertical"></i></span></td>
                ${nameCell}
                ${assigneeCell}
                <td>${t.deadline || '-'}</td>
                <td><span class="task-badge ${badgeClass}">${this.escapeHtml(t.is_bug ? 'Bug' : (t.priority?.name || 'Low'))}</span></td>
                ${actionCell}
            </tr>
        `;
    }

    initBoardDragAndDrop() {
        if (!this.canUpdateTaskStatus) return;
        const cards = this.pageRoot.querySelectorAll('.task-card[draggable="true"]');
        const columns = this.pageRoot.querySelectorAll('.task-column');
        let draggedCard = null;

        cards.forEach(card => {
            card.replaceWith(card.cloneNode(true));
        });
        const cardsNew = this.pageRoot.querySelectorAll('.task-card[draggable="true"]');

        cardsNew.forEach(card => {
            card.addEventListener('dragstart', (e) => {
                if (e.target.closest('.task-card-dropdown') || e.target.closest('.btn-assign-task') || e.target.closest('.btn-unassign-task') || e.target.closest('.btn-create-bug-task')) {
                    e.preventDefault();
                    return;
                }
                draggedCard = card;
                card.classList.add('is-dragging');
                e.dataTransfer.effectAllowed = 'move';
                e.dataTransfer.setData('text/plain', card.dataset.idTask || '');
            });
            card.addEventListener('dragend', () => {
                if (draggedCard) draggedCard.classList.remove('is-dragging');
                draggedCard = null;
                columns.forEach(c => c.classList.remove('dropzone-active'));
            });
        });

        columns.forEach(col => {
            const zone = col.querySelector('.task-dropzone') || col;
            const onDrop = async (e) => {
                e.preventDefault();
                e.stopPropagation();
                col.classList.remove('dropzone-active');
                const idTask = (draggedCard && draggedCard.dataset.idTask) || e.dataTransfer.getData('text/plain');
                const newStatus = col.dataset.status;
                if (!idTask || !newStatus || !this.currentProject) return;
                const ok = await this.patchTaskStatus(idTask, newStatus);
                if (ok) {
                    this.loadTasks(this.currentProject.id_project);
                } else if (this.currentProject) {
                    this.loadTasks(this.currentProject.id_project);
                }
            };
            col.removeEventListener('dragover', col._dragover);
            col.removeEventListener('drop', col._drop);
            col._dragover = (e) => {
                if (!draggedCard) return;
                e.preventDefault();
                e.dataTransfer.dropEffect = 'move';
                col.classList.add('dropzone-active');
            };
            col._drop = onDrop;
            col.addEventListener('dragover', col._dragover);
            col.addEventListener('drop', col._drop);
        });
        this.pageRoot.querySelectorAll('.task-column').forEach(c => {
            c.addEventListener('dragleave', (e) => {
                if (!c.contains(e.relatedTarget)) c.classList.remove('dropzone-active');
            });
        });
    }

    initListDragAndDrop() {
        if (!this.canUpdateTaskStatus) return;
        const rows = this.pageRoot.querySelectorAll('.task-row[draggable="true"]');
        const bodies = this.pageRoot.querySelectorAll('.task-list-body');
        let draggedRow = null;

        rows.forEach(row => {
            row.addEventListener('dragstart', (e) => {
                if (e.target.closest('button, a, input, select, textarea')) {
                    e.preventDefault();
                    return;
                }
                draggedRow = row;
                row.classList.add('is-dragging');
                e.dataTransfer.effectAllowed = 'move';
                e.dataTransfer.setData('text/plain', row.dataset.idTask || '');
            });
            row.addEventListener('dragend', () => {
                if (draggedRow) draggedRow.classList.remove('is-dragging');
                draggedRow = null;
                bodies.forEach(b => b.classList.remove('dropzone-active'));
            });
        });

        bodies.forEach(body => {
            const table = body.closest('table');
            const status = table ? table.dataset.listGroup : null;
            body.removeEventListener('dragover', body._dragover);
            body.removeEventListener('drop', body._drop);
            body._dragover = (e) => {
                if (!draggedRow) return;
                e.preventDefault();
                e.dataTransfer.dropEffect = 'move';
                body.classList.add('dropzone-active');
            };
            body._drop = async (e) => {
                e.preventDefault();
                e.stopPropagation();
                body.classList.remove('dropzone-active');
                const idTask = (draggedRow && draggedRow.dataset.idTask) || e.dataTransfer.getData('text/plain');
                const st = body.closest('table')?.dataset?.listGroup;
                if (!idTask || !st || !this.currentProject) return;
                const ok = await this.patchTaskStatus(idTask, st);
                this.loadTasks(this.currentProject.id_project);
            };
            body.addEventListener('dragover', body._dragover);
            body.addEventListener('drop', body._drop);
        });
    }

    getBoardDropPosition(container, mouseY) {
        const els = [...container.querySelectorAll('.task-card[draggable="true"]:not(.is-dragging)')];
        return els.reduce((closest, el) => {
            const box = el.getBoundingClientRect();
            const offset = mouseY - box.top - box.height / 2;
            if (offset < 0 && offset > closest.offset) return { offset, element: el };
            return closest;
        }, { offset: Number.NEGATIVE_INFINITY, element: null }).element;
    }

    getListDropPosition(container, mouseY) {
        const els = [...container.querySelectorAll('.task-row[draggable="true"]:not(.is-dragging)')];
        return els.reduce((closest, el) => {
            const box = el.getBoundingClientRect();
            const offset = mouseY - box.top - box.height / 2;
            if (offset < 0 && offset > closest.offset) return { offset, element: el };
            return closest;
        }, { offset: Number.NEGATIVE_INFINITY, element: null }).element;
    }

    resetAddTaskModalFormDefaults() {
        const isBugEl = document.getElementById('addTaskIsBug');
        const srcEl = document.getElementById('addTaskSourceTaskId');
        const row = document.getElementById('addTaskScoringRow');
        const hint = document.getElementById('addTaskBugHint');
        const title = document.getElementById('addTaskModalTitle');
        if (isBugEl) isBugEl.value = '0';
        if (srcEl) srcEl.value = '';
        if (row) row.classList.remove('d-none');
        if (hint) hint.classList.add('d-none');
        if (title) title.textContent = 'Tambah Task';
    }

    bindAddTaskModalReset() {
        const addModalEl = document.getElementById('addTaskModal');
        if (!addModalEl || this._addTaskModalResetBound) return;
        this._addTaskModalResetBound = true;
        if (window.$ && typeof window.$.fn.modal === 'function') {
            window.$(addModalEl).on('hidden.bs.modal', () => this.resetAddTaskModalFormDefaults());
        }
    }

    openAddBugModal(sourceTask) {
        if (!this.currentProject || !sourceTask) {
            alert('Proyek atau task tidak tersedia.');
            return;
        }
        this.resetAddTaskModalFormDefaults();
        const isBugEl = document.getElementById('addTaskIsBug');
        const srcEl = document.getElementById('addTaskSourceTaskId');
        const row = document.getElementById('addTaskScoringRow');
        const hint = document.getElementById('addTaskBugHint');
        const title = document.getElementById('addTaskModalTitle');
        if (isBugEl) isBugEl.value = '1';
        if (srcEl) srcEl.value = sourceTask.id_task || '';
        if (row) row.classList.add('d-none');
        if (hint) hint.classList.remove('d-none');
        if (title) title.textContent = 'Tambah Task Bug';
        document.getElementById('addTaskProjectId').value = this.currentProject.id_project;
        document.getElementById('addTaskName').value = `[Bug] ${sourceTask.name || 'Task'}`;
        document.getElementById('addTaskDesc').value = `Bug terkait task: ${sourceTask.name || '-'}\n\n`;
        const dl = document.getElementById('addTaskDeadline');
        if (dl) dl.value = '';
        if (window.$ && typeof window.$('#addTaskModal').modal === 'function') window.$('#addTaskModal').modal('show');
        else document.getElementById('addTaskModal')?.classList.add('show');
    }

    bindAddTask() {
        if (!this.btnAddTask) return;
        this.btnAddTask.addEventListener('click', async () => {
            if (!this.currentProject) {
                alert('Proyek tidak tersedia.');
                return;
            }
            const loaded = await this.ensureOptionsLoaded();
            if (!loaded) {
                alert('Gagal memuat daftar bobot dan prioritas. Muat ulang halaman.');
                return;
            }
            this.resetAddTaskModalFormDefaults();
            document.getElementById('addTaskProjectId').value = this.currentProject.id_project;
            document.getElementById('addTaskName').value = '';
            document.getElementById('addTaskDesc').value = '';
            document.getElementById('addTaskDeadline').value = '';
            this.populateWeightPrioritySelects('addTaskWeight', 'addTaskPriority');
            const addModal = document.getElementById('addTaskModal');
            if (window.$ && typeof window.$(addModal).modal === 'function') {
                window.$(addModal).modal('show');
            } else {
                addModal?.classList.add('show');
            }
        });

        const btnSubmit = document.getElementById('btnSubmitAddTask');
        if (btnSubmit) {
            btnSubmit.addEventListener('click', () => this.submitAddTask());
        }
    }

    async loadEmployeesForAddTask(projectId) {
        const sel = document.getElementById('addTaskAssignee');
        if (!sel) return;
        sel.innerHTML = '<option value="">Memuat...</option>';
        try {
            const url = this.employeesUrlTemplate.replace('{id}', projectId);
            const res = await window.fetchWithAuth(url, { method: 'GET' });
            const json = await res.json();
            const list = (json.data || []);
            sel.innerHTML = '<option value="">Pilih karyawan</option>' +
                list.map(u => `<option value="${u.id}">${this.escapeHtml(u.name || u.email || '-')}</option>`).join('');
        } catch (err) {
            sel.innerHTML = '<option value="">Gagal memuat</option>';
        }
    }

    async submitAddTask() {
        const projectId = document.getElementById('addTaskProjectId')?.value;
        const name = document.getElementById('addTaskName')?.value?.trim();
        const idWeight = document.getElementById('addTaskWeight')?.value;
        const idPriority = document.getElementById('addTaskPriority')?.value;
        const description = document.getElementById('addTaskDesc')?.value?.trim() || '';
        const deadline = document.getElementById('addTaskDeadline')?.value || null;
        const isBug = document.getElementById('addTaskIsBug')?.value === '1';
        const idSourceTask = document.getElementById('addTaskSourceTaskId')?.value;

        if (!projectId || !name) {
            alert('Nama task wajib diisi.');
            return;
        }
        if (isBug) {
            if (!idSourceTask) {
                alert('Task sumber bug tidak valid.');
                return;
            }
        } else if (!idWeight || !idPriority) {
            alert('Nama task, bobot, dan prioritas wajib diisi.');
            return;
        }

        const btn = document.getElementById('btnSubmitAddTask');
        const originalHtml = btn ? btn.innerHTML : '';

        try {
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = `
                    <span class="spinner-border spinner-border-sm mr-1" role="status" aria-hidden="true"></span>
                    Menyimpan...
                `;
            }

            const payload = isBug
                ? {
                    id_project: projectId,
                    name,
                    description,
                    deadline: deadline || null,
                    is_bug: true,
                    id_source_task: idSourceTask,
                }
                : {
                    id_project: projectId,
                    id_weight: idWeight,
                    id_priority: idPriority,
                    name,
                    description,
                    deadline: deadline || null,
                };

            const res = await window.fetchWithAuth(this.tasksUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', ...(window.getAuthHeaders ? window.getAuthHeaders() : {}) },
                body: JSON.stringify(payload)
            });
            const json = await res.json();
            if (json.status === 'success') {
                if (window.$ && window.$('#addTaskModal').modal) window.$('#addTaskModal').modal('hide');
                else document.getElementById('addTaskModal').classList.remove('show');
                if (this.currentProject) this.loadTasks(this.currentProject.id_project);
            } else {
                alert(json.message || 'Gagal membuat task');
            }
        } catch (err) {
            alert('Gagal membuat task');
        } finally {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = originalHtml || '<i class="fas fa-plus mr-1"></i> Buat Task';
            }
        }
    }

    bindAssignMember() {
        const btn = document.getElementById('btnAssignMember');
        if (!btn || this.apiPrefix !== 'pm' || !this.assignMemberModal) return;

        // Buka modal assign member untuk proyek saat ini
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            if (!this.currentProject) {
                alert('Pilih proyek terlebih dahulu.');
                return;
            }
            this.assignModalPurpose = 'project';
            this._taskBeingAssigned = null;
            this.assignTaskMembers = [];
            if (this.assignMemberSearch) {
                this.assignMemberSearch.value = '';
            }
            this.setAssignMemberModalHint('Pilih karyawan untuk ditambahkan sebagai anggota proyek ini.');
            const titleEl = document.getElementById('assignMemberModalTitle');
            if (titleEl) titleEl.textContent = 'Assign Member ke Proyek';
            this.loadAssignableMembers(this.currentProject.id_project);
            if (window.$ && typeof window.$.fn.modal === 'function') {
                window.$(this.assignMemberModal).modal('show');
            } else {
                this.assignMemberModal.classList.add('show');
            }
        });
    }

    initSearch() {
        if (!this.searchInput) return;
        this.searchInput.addEventListener('input', () => {
            const kw = this.searchInput.value.toLowerCase().trim();
            this.pageRoot.querySelectorAll('.task-card').forEach(card => {
                const text = (card.textContent || '').toLowerCase();
                card.style.display = !kw || text.includes(kw) ? '' : 'none';
            });
            this.pageRoot.querySelectorAll('.task-row').forEach(row => {
                const text = (row.textContent || '').toLowerCase();
                row.style.display = !kw || text.includes(kw) ? '' : 'none';
            });
        });
    }

    escapeHtml(s) {
        if (!s) return '';
        const d = document.createElement('div');
        d.textContent = s;
        return d.innerHTML;
    }

    // ===== Assign member ke proyek (modal di halaman Task, khusus PM) =====
    async loadAssignableMembers(projectId) {
        if (!this.assignMemberList) return;
        this.assignModalPurpose = 'project';
        this.assignMemberList.innerHTML = '<div class="text-center py-3 text-muted">Memuat daftar karyawan...</div>';
        try {
            const url = `/api/pm/projects/${projectId}/employees-to-assign`;
            const res = await window.fetchWithAuth(url, { method: 'GET' });
            const json = await res.json();
            if (json.status !== 'success') throw new Error(json.message || 'Gagal memuat karyawan');
            this.assignableMembers = (json.data || []).map(e => ({
                id: e.id,
                name: e.name,
                email: e.email,
                role: e.role || '',
                assigned: false,
            }));
            this.renderAssignableMembers();
        } catch (err) {
            console.error('Error load employees-to-assign:', err);
            this.assignMemberList.innerHTML = '<div class="text-danger py-3">Gagal memuat daftar karyawan.</div>';
        }
    }

    renderAssignableMembers() {
        if (!this.assignMemberList) return;
        const keyword = (this.assignMemberSearch?.value || '').toLowerCase().trim();
        const data = this.assignableMembers.filter(m => {
            if (!keyword) return true;
            return (
                String(m.name || '').toLowerCase().includes(keyword) ||
                String(m.email || '').toLowerCase().includes(keyword)
            );
        });

        if (!data.length) {
            this.assignMemberList.innerHTML = '<div class="text-muted py-3">Tidak ada karyawan yang dapat ditambahkan.</div>';
            return;
        }

        const rows = data.map(m => {
            const actionHtml = m.assigned
                ? '<span class="text-success font-weight-600">Assigned</span>'
                : `<button type="button" class="btn btn-sm btn-outline-primary btn-assign-member" data-id="${m.id}">Assign</button>`;
            const r = String(m.role || '').toLowerCase();
            const roleHint = r.includes('project manager') || r === 'pm'
                ? '<span class="badge badge-secondary ml-1 align-middle" title="Boleh juga jadi PM di proyek lain">PM</span>'
                : '';

            return `
                <div class="list-group-item d-flex align-items-center justify-content-between member-item">
                    <div class="d-flex align-items-center">
                        <div class="member-avatar mr-3">
                            <img src="${window.assetAvatar || '/images/avatar-1.png'}" alt="${this.escapeHtml(m.name || '')}">
                        </div>
                        <div>
                            <div class="member-name font-weight-600">${this.escapeHtml(m.name || '-')}${roleHint}</div>
                            <div class="text-muted small">${this.escapeHtml(m.email || '')}</div>
                        </div>
                    </div>
                    <div class="member-action">
                        ${actionHtml}
                    </div>
                </div>
            `;
        }).join('');

        this.assignMemberList.innerHTML = rows;

        this.assignMemberList.querySelectorAll('.btn-assign-member').forEach(btn => {
            btn.addEventListener('click', () => {
                const userId = btn.getAttribute('data-id');
                this.assignProjectMember(userId);
            });
        });
    }

    async assignProjectMember(userId) {
        if (!this.currentProject || !userId) return;
        try {
            const url = `/api/pm/projects/${this.currentProject.id_project}/members`;
            const payload = { members: [userId] };
            const res = await window.fetchWithAuth(url, {
                method: 'POST',
                headers: window.getAuthHeaders ? window.getAuthHeaders() : { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload),
            });
            const json = await res.json().catch(() => ({}));
            if (!res.ok || json.status !== 'success') {
                alert(json.message || 'Gagal menambahkan anggota.');
                return;
            }
            const target = this.assignableMembers.find(m => m.id === userId);
            if (target) target.assigned = true;
            this.renderAssignableMembers();
            // refresh header agar avatar di-update
            this.loadProjectsAndSelect(this.currentProject.id_project);
        } catch (err) {
            console.error('Error assign member:', err);
            alert('Terjadi kesalahan saat menambahkan anggota.');
        }
    }
}

document.addEventListener('DOMContentLoaded', () => {
    new TaskBoardListPage();
});
