(function () {
    "use strict";

    const MAX_FILE_SIZE = 2 * 1024 * 1024;
    const ALLOWED_EXTENSIONS = ["pdf", "jpg", "jpeg", "png"];
    const ALLOWED_MIME_TYPES = [
        "application/pdf",
        "image/jpeg",
        "image/png",
    ];

    function getHeaders() {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || "";
        const authToken = typeof window.getAuthToken === "function" ? window.getAuthToken() : "";
        const headers = {
            Accept: "application/json",
            "X-Requested-With": "XMLHttpRequest",
        };

        if (csrfToken) {
            headers["X-CSRF-TOKEN"] = csrfToken;
        }

        if (authToken) {
            headers.Authorization = `Bearer ${authToken}`;
        }

        return headers;
    }

    function escapeHtml(value) {
        return String(value ?? "")
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }

    function showAlert(element, type, message) {
        if (!element) return;
        element.innerHTML = `
            <div class="alert alert-${type}" role="alert">
                ${escapeHtml(message)}
            </div>
        `;
    }

    function getInputValue(id) {
        return String(document.getElementById(id)?.value || "").trim();
    }

    function getTextareaValue(name) {
        return String(document.querySelector(`textarea[name="${name}"]`)?.value || "").trim();
    }

    function getFileExtension(fileName) {
        const segments = String(fileName || "").toLowerCase().split(".");
        return segments.length > 1 ? segments.pop() : "";
    }

    function formatFileSize(size) {
        if (!Number.isFinite(size) || size <= 0) {
            return "0 KB";
        }

        if (size < 1024) {
            return `${size} B`;
        }

        if (size < 1024 * 1024) {
            return `${(size / 1024).toFixed(1)} KB`;
        }

        return `${(size / (1024 * 1024)).toFixed(2)} MB`;
    }

    function classifyFile(file) {
        const extension = getFileExtension(file?.name || "");
        const mimeType = String(file?.type || "").toLowerCase();

        if (extension === "pdf" || mimeType === "application/pdf") {
            return "pdf";
        }

        return "image";
    }

    function validateProofFile(file) {
        if (!file) return null;

        const extension = getFileExtension(file.name);
        const mimeType = String(file.type || "").toLowerCase();
        const isExtensionAllowed = ALLOWED_EXTENSIONS.includes(extension);
        const isMimeAllowed = !mimeType || ALLOWED_MIME_TYPES.includes(mimeType);

        if (!isExtensionAllowed || !isMimeAllowed) {
            return "Format bukti lembur tidak didukung. Gunakan PDF, JPG, JPEG, atau PNG.";
        }

        if (file.size > MAX_FILE_SIZE) {
            return "Ukuran file bukti lembur maksimal 2MB.";
        }

        return null;
    }

    function updateProofHint(hintElement, message, isError) {
        if (!hintElement) return;
        hintElement.textContent = message;
        hintElement.classList.remove("text-muted", "text-danger");
        hintElement.classList.add(isError ? "text-danger" : "text-muted");
    }

    function initProofUploader(alertElement) {
        const dropzone = document.getElementById("overtimeProofDropzone");
        const fileInput = document.getElementById("inputEvidence");
        const emptyState = document.getElementById("overtimeProofEmptyState");
        const previewState = document.getElementById("overtimeProofPreviewState");
        const previewImage = document.getElementById("overtimeProofPreviewImage");
        const previewPdf = document.getElementById("overtimeProofPreviewPdf");
        const fileNameText = document.getElementById("overtimeProofFileName");
        const fileMetaText = document.getElementById("overtimeProofFileMeta");
        const fileTypeBadge = document.getElementById("overtimeProofTypeBadge");
        const removeButton = document.getElementById("removeEvidenceBtn");
        const changeButton = document.getElementById("changeEvidenceBtn");
        const hintElement = document.getElementById("overtimeProofValidationHint");

        if (!dropzone || !fileInput) {
            return { getFile: () => null, reset: () => {} };
        }

        let currentPreviewUrl = "";
        let selectedFile = null;

        function revokePreviewUrl() {
            if (currentPreviewUrl) {
                URL.revokeObjectURL(currentPreviewUrl);
                currentPreviewUrl = "";
            }
        }

        function setPreviewVisibility(hasFile) {
            if (hasFile) {
                dropzone.classList.add("has-file");
                emptyState?.classList.add("d-none");
                previewState?.classList.remove("d-none");
            } else {
                dropzone.classList.remove("has-file");
                emptyState?.classList.remove("d-none");
                previewState?.classList.add("d-none");
            }
        }

        function clearPreview() {
            revokePreviewUrl();
            if (previewImage) {
                previewImage.src = "";
                previewImage.classList.add("d-none");
            }
            if (previewPdf) {
                previewPdf.src = "about:blank";
                previewPdf.classList.add("d-none");
            }
            if (fileNameText) fileNameText.textContent = "-";
            if (fileMetaText) fileMetaText.textContent = "-";
            if (fileTypeBadge) fileTypeBadge.textContent = "FILE";
            setPreviewVisibility(false);
        }

        function assignFile(file) {
            selectedFile = file;
            try {
                const transfer = new DataTransfer();
                transfer.items.add(file);
                fileInput.files = transfer.files;
            } catch (error) {
                // Browser fallback: tetap gunakan selectedFile untuk proses submit.
            }
        }

        function renderSelectedFile(file) {
            clearPreview();

            if (!file) {
                updateProofHint(hintElement, "Belum ada file dipilih.", false);
                return;
            }

            const fileType = classifyFile(file);
            const metaText = `${fileType.toUpperCase()} • ${formatFileSize(file.size)}`;
            if (fileNameText) fileNameText.textContent = file.name || "Bukti lembur";
            if (fileMetaText) fileMetaText.textContent = metaText;
            if (fileTypeBadge) fileTypeBadge.textContent = fileType.toUpperCase();

            if (fileType === "pdf") {
                currentPreviewUrl = URL.createObjectURL(file);
                if (previewPdf) {
                    previewPdf.src = currentPreviewUrl;
                    previewPdf.classList.remove("d-none");
                }
            } else {
                const reader = new FileReader();
                reader.onload = function (event) {
                    if (previewImage) {
                        previewImage.src = String(event.target?.result || "");
                        previewImage.classList.remove("d-none");
                    }
                };
                reader.readAsDataURL(file);
            }

            setPreviewVisibility(true);
            updateProofHint(hintElement, "File siap dikirim bersama pengajuan lembur.", false);
        }

        function clearSelectedFile() {
            fileInput.value = "";
            selectedFile = null;
            clearPreview();
            updateProofHint(hintElement, "Belum ada file dipilih.", false);
        }

        function onIncomingFile(file) {
            const validationMessage = validateProofFile(file);
            if (validationMessage) {
                clearSelectedFile();
                showAlert(alertElement, "danger", validationMessage);
                updateProofHint(hintElement, validationMessage, true);
                return;
            }

            assignFile(file);
            renderSelectedFile(file);
        }

        dropzone.addEventListener("click", function (event) {
            if (event.target.closest("#removeEvidenceBtn, #changeEvidenceBtn, label[for='inputEvidence']")) {
                return;
            }
            fileInput.click();
        });

        dropzone.addEventListener("keydown", function (event) {
            if (event.key === "Enter" || event.key === " ") {
                event.preventDefault();
                fileInput.click();
            }
        });

        dropzone.addEventListener("dragover", function (event) {
            event.preventDefault();
            dropzone.classList.add("has-file");
        });

        dropzone.addEventListener("dragleave", function () {
            if (!fileInput.files?.length) {
                dropzone.classList.remove("has-file");
            }
        });

        dropzone.addEventListener("drop", function (event) {
            event.preventDefault();
            const file = event.dataTransfer?.files?.[0] || null;
            if (file) {
                onIncomingFile(file);
            } else if (!fileInput.files?.length) {
                dropzone.classList.remove("has-file");
            }
        });

        fileInput.addEventListener("change", function () {
            const file = fileInput.files?.[0] || null;
            if (file) {
                onIncomingFile(file);
            } else {
                clearSelectedFile();
            }
        });

        removeButton?.addEventListener("click", function (event) {
            event.preventDefault();
            clearSelectedFile();
        });

        changeButton?.addEventListener("click", function (event) {
            event.preventDefault();
            fileInput.click();
        });

        return {
            getFile: function () {
                return fileInput.files?.[0] || selectedFile || null;
            },
            reset: clearSelectedFile,
        };
    }

    function validateInput(payload) {
        if (!payload.date) {
            return "Tanggal lembur wajib diisi.";
        }
        if (!payload.start_overtime || !payload.end_overtime) {
            return "Jam lembur mulai dan berakhir wajib diisi.";
        }
        if (!payload.description) {
            return "Uraian kegiatan lembur wajib diisi.";
        }
        if (payload.start_overtime >= payload.end_overtime) {
            return "Jam lembur berakhir harus lebih besar dari jam mulai.";
        }

        return null;
    }

    async function submitOvertime(form, submitButton, alertElement, proofUploader) {
        const payload = {
            date: getInputValue("tgl-mulai"),
            start_overtime: getInputValue("jamMulai"),
            end_overtime: getInputValue("jamAkhir"),
            description: getTextareaValue("alasan"),
        };

        const validationMessage = validateInput(payload);
        if (validationMessage) {
            showAlert(alertElement, "danger", validationMessage);
            return;
        }

        const formData = new FormData();
        formData.append("date", payload.date);
        formData.append("start_overtime", payload.start_overtime);
        formData.append("end_overtime", payload.end_overtime);
        formData.append("description", payload.description);

        const proofFile = proofUploader?.getFile ? proofUploader.getFile() : null;
        const proofValidation = validateProofFile(proofFile);
        if (proofValidation) {
            showAlert(alertElement, "danger", proofValidation);
            return;
        }

        if (proofFile) {
            formData.append("proof", proofFile);
        }

        const originalText = submitButton.innerHTML;
        submitButton.disabled = true;
        submitButton.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i> Mengirim...';

        try {
            const submitUrl = String(form.dataset.submitUrl || "/api/overtime-employee");
            const response = await fetch(submitUrl, {
                method: "POST",
                credentials: "same-origin",
                headers: getHeaders(),
                body: formData,
            });

            const result = await response.json().catch(() => ({}));
            if (!response.ok) {
                const firstError = result?.errors ? Object.values(result.errors)[0]?.[0] : null;
                throw new Error(firstError || result.message || "Gagal mengajukan lembur.");
            }

            showAlert(alertElement, "success", result.message || "Pengajuan lembur berhasil dikirim.");
            form.reset();
            proofUploader?.reset?.();

            const historyUrl = form.dataset.historyUrl || "/karyawan/overtime-histories";
            setTimeout(function () {
                window.location.href = historyUrl;
            }, 900);
        } catch (error) {
            showAlert(alertElement, "danger", error.message || "Gagal mengajukan lembur.");
        } finally {
            submitButton.disabled = false;
            submitButton.innerHTML = originalText;
        }
    }

    document.addEventListener("DOMContentLoaded", function () {
        const form = document.getElementById("overtimeApplicationForm");
        const submitButton = document.getElementById("submitOvertimeButton");
        const alertElement = document.getElementById("overtimeApplicationAlert");

        if (!form || !submitButton) return;
        const proofUploader = initProofUploader(alertElement);

        form.addEventListener("submit", function (event) {
            event.preventDefault();
            submitOvertime(form, submitButton, alertElement, proofUploader);
        });
    });
})();
