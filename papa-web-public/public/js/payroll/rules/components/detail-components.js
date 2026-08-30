function readJsonConfig(elementId) {
    const el = document.getElementById(elementId);
    if (!el) {
        return {};
    }

    try {
        return JSON.parse(el.textContent || '{}');
    } catch (error) {
        console.error('Invalid JSON config:', elementId, error);
        return {};
    }
}

const detailComponentConfig = readJsonConfig('payroll-detail-component-config');

async function toggleStatus(action) {
            if (!confirm('Yakin ingin mengubah status komponen ini?')) return;

            const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            try {
                const response = await fetch(
                    `${detailComponentConfig.baseUrl}/${action}`, {
                        method: 'POST',
                        credentials: 'same-origin', 
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': token,
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    }
                );

                const result = await response.json().catch(() => ({}));

                if (!response.ok) {
                    alert(result.message ?? 'Gagal mengubah status');
                    return;
                }

                alert(result.message ?? 'Berhasil');
                location.reload();

            } catch (error) {
                console.error(error);
                alert('Terjadi kesalahan sistem');
            }
        }
