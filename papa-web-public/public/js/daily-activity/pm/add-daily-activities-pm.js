let activityCounter = 0;
let isSavingDailyActivities = false;

document.addEventListener('DOMContentLoaded', function () {
    addActivityField();
    bindDailyActivitySaveButton();
});

function setPriority(element, value) {
    if (element && element.preventDefault) {
        element.preventDefault();
    }
    const dropdown = element.closest('.dropdown');
    const button = dropdown.querySelector('button');
    const icon = element.querySelector('i').outerHTML;
    const text = element.textContent.trim();

    button.innerHTML = `${icon} ${text}`;
    dropdown.querySelector('.priority-value').value = value === 'clear' ? '' : value;
}

function addActivityField() {
    const container = document.getElementById('activity-items-container');
    const activityItem = document.createElement('div');
    activityItem.className = 'activity-item';
    activityItem.innerHTML = `
        <div class="row align-items-start">
            <div class="col-md-8">
                <textarea class="activity-textarea" placeholder="Uraian kegiatan harian anda" rows="2"></textarea>
            </div>
            <div class="col-md-4">
                <div class="priority-action-container">
                    <div class="priority-dropdown-container">
                        <div class="dropdown">
                            <button class="btn btn-light dropdown-toggle w-100 text-left"
                                    type="button"
                                    data-toggle="dropdown"
                                    data-display="static"
                                    aria-expanded="false">
                                <i class="fas fa-flag text-secondary mr-2"></i> Pilih Prioritas
                            </button>
                            <div class="dropdown-menu w-100 dropdown-menu-end">
                                <a class="dropdown-item d-flex align-items-center" href="#" onclick="setPriority(this, 'urgent'); return false;">
                                <i class="fas fa-flag text-danger mr-2"></i> Urgent
                                </a>
                                <a class="dropdown-item d-flex align-items-center" href="#" onclick="setPriority(this, 'high'); return false;">
                                <i class="fas fa-flag text-primary mr-2"></i> High
                                </a>
                                <a class="dropdown-item d-flex align-items-center" href="#" onclick="setPriority(this, 'normal'); return false;">
                                <i class="fas fa-flag text-success mr-2"></i> Normal
                                </a>
                                <a class="dropdown-item d-flex align-items-center" href="#" onclick="setPriority(this, 'low'); return false;">
                                <i class="fas fa-flag text-muted mr-2"></i> Low
                                </a>
                                <a class="dropdown-item d-flex align-items-center" href="#" onclick="setPriority(this, 'clear'); return false;">
                                <i class="fas fa-ban text-secondary mr-2"></i> Clear
                                </a>
                            </div>
                            <input type="hidden" name="activities[${activityCounter}][priority]" class="priority-value" value="">
                        </div>
                    </div>
                    <div class="action-buttons d-flex gap-2">
                        <button type="button" class="btn btn-filter btn-action d-flex align-items-center justify-content-center"
                            onclick="addActivityField()">
                            <i class="fas fa-plus"></i>
                        </button>

                        <button type="button" class="btn btn-filter btn-action d-flex align-items-center justify-content-center btn-minus"
                            onclick="removeActivityField(this)" ${activityCounter === 0 ? 'disabled' : ''}>
                            <i class="fas fa-minus"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    `;
    container.appendChild(activityItem);
    activityCounter++;
    updateMinusButtons();
}

function removeActivityField(button) {
    const activityItem = button.closest('.activity-item');
    if (activityItem) {
        activityItem.remove();
        updateMinusButtons();
    }
}

function updateMinusButtons() {
    const activityItems = document.querySelectorAll('.activity-item');
    const minusButtons = document.querySelectorAll('.btn-minus');

    if (activityItems.length <= 1) {
        minusButtons.forEach((button) => {
            button.disabled = true;
        });
    } else {
        minusButtons.forEach((button) => {
            button.disabled = false;
        });
    }
}

function bindDailyActivitySaveButton() {
    const btn = document.getElementById('btn-save-daily-activities');
    if (!btn || btn.dataset.bound === '1') return;
    btn.dataset.bound = '1';
    btn.addEventListener('click', () => saveDailyActivities());
}

async function saveDailyActivities() {
    if (isSavingDailyActivities) return;

    const form = document.getElementById('daily-activity-form');
    if (!form) return;

    const storeUrl = (form.dataset.storeUrl || '/api/pm/daily-activities').trim();
    if (!storeUrl.includes('/api/')) {
        alert('URL penyimpanan tidak valid. Muat ulang halaman.');
        return;
    }
    const redirectUrl = form.dataset.redirectUrl || '/pm/daily-activity-history';
    const userId = form.dataset.userId;
    const date = document.getElementById('activity-date')?.value;

    if (typeof window.fetchWithAuth !== 'function') {
        alert('Script autentikasi belum dimuat. Muat ulang halaman.');
        return;
    }
    if (!userId) {
        alert('Sesi tidak valid. Silakan login ulang.');
        return;
    }
    if (!date) {
        alert('Tanggal wajib diisi.');
        return;
    }

    const items = document.querySelectorAll('.activity-item');
    const payloads = [];

    items.forEach((item) => {
        const description = item.querySelector('textarea')?.value?.trim();
        if (!description) return;

        const priority = item.querySelector('.priority-value')?.value?.trim() || '';
        const priorityLabel = priority ? `[${priority}] ` : '';
        const fullDescription = `${priorityLabel}${description}`;
        const name = description.length > 150 ? description.substring(0, 147) + '...' : description;

        payloads.push({
            id_user: userId,
            name,
            description: fullDescription,
            date,
        });
    });

    if (!payloads.length) {
        alert('Minimal satu uraian kegiatan harian wajib diisi.');
        return;
    }

    const submitBtn = document.getElementById('btn-save-daily-activities');
    const originalHtml = submitBtn ? submitBtn.innerHTML : '';

    isSavingDailyActivities = true;

    try {
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm mr-1"></span> Menyimpan...';
        }

        const headers = window.getAuthHeaders();

        for (const payload of payloads) {
            const res = await window.fetchWithAuth(storeUrl, {
                method: 'POST',
                headers,
                body: JSON.stringify(payload),
            });
            const json = await res.json().catch(() => ({}));
            if (!res.ok || json.status !== 'success') {
                throw new Error(json.message || 'Gagal menyimpan kegiatan harian');
            }
        }

        window.location.href = redirectUrl;
    } catch (err) {
        console.error('Save daily activities:', err);
        alert(err.message || 'Gagal menyimpan kegiatan harian.');
    } finally {
        isSavingDailyActivities = false;
        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalHtml;
        }
    }
}
