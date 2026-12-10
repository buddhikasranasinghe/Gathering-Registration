import './toasts.js';
import { announcePendingUpload, initDirectUploads, isUploadPending, resetDirectUpload } from './direct-upload.js';

const THEME_KEY = 'theme';

const applyTheme = (isDark) => {
    document.documentElement.classList.toggle('dark', isDark);
    document.querySelectorAll('[data-theme-toggle]').forEach((toggle) => {
        toggle.setAttribute('aria-pressed', String(isDark));
    });
};

const storedTheme = () => {
    try {
        return localStorage.getItem(THEME_KEY);
    } catch {
        return null;
    }
};

const prefersDark = () => window.matchMedia?.('(prefers-color-scheme: dark)').matches ?? false;

const formatFileSize = (bytes) => {
    if (! Number.isFinite(bytes) || bytes <= 0) {
        return '0 KB';
    }

    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
};

const setSubmitButtonBusy = (button) => {
    if (! (button instanceof HTMLButtonElement || button instanceof HTMLInputElement)) {
        return;
    }

    if (button.dataset.submitBusy === 'true') {
        return;
    }

    button.dataset.submitBusy = 'true';
    button.dataset.submitWasDisabled = String(button.disabled);
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');

    if (button instanceof HTMLInputElement) {
        button.dataset.submitOriginalValue = button.value;
        button.value = 'Working…';

        return;
    }

    const spinner = document.createElement('span');

    spinner.className = 'submit-spinner';
    spinner.dataset.submitSpinner = 'true';
    spinner.setAttribute('aria-hidden', 'true');

    button.prepend(spinner);
};

const resetSubmitButton = (button) => {
    if (! (button instanceof HTMLButtonElement || button instanceof HTMLInputElement)) {
        return;
    }

    button.disabled = button.dataset.submitWasDisabled === 'true';
    button.removeAttribute('aria-busy');

    if (button instanceof HTMLInputElement && button.dataset.submitOriginalValue !== undefined) {
        button.value = button.dataset.submitOriginalValue;
    }

    button.querySelectorAll('[data-submit-spinner]').forEach((spinner) => spinner.remove());

    delete button.dataset.submitBusy;
    delete button.dataset.submitWasDisabled;
    delete button.dataset.submitOriginalValue;
};

const resetSubmittingForm = (form) => {
    form.querySelectorAll('[data-submit-busy="true"]').forEach(resetSubmitButton);

    delete form.dataset.submitting;
    form.removeAttribute('aria-busy');
};

applyTheme(storedTheme() ? storedTheme() === 'dark' : prefersDark());

document.addEventListener('submit', (event) => {
    const form = event.target;

    if (! (form instanceof HTMLFormElement) || (form.getAttribute('method') ?? 'get').toLowerCase() !== 'post') {
        return;
    }

    if (form.dataset.submitting === 'true') {
        event.preventDefault();

        return;
    }

    if (isUploadPending(form)) {
        event.preventDefault();
        announcePendingUpload(form);

        return;
    }

    form.dataset.submitting = 'true';
    form.setAttribute('aria-busy', 'true');

    if (event.submitter) {
        setSubmitButtonBusy(event.submitter);
    }

    form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach((button) => {
        if (button !== event.submitter) {
            setSubmitButtonBusy(button);
        }
    });
});

window.addEventListener('pageshow', (event) => {
    if (! event.persisted) {
        return;
    }

    document.querySelectorAll('form[data-submitting="true"]').forEach(resetSubmittingForm);
    document.querySelectorAll('[data-submit-busy="true"]').forEach(resetSubmitButton);
});

document.addEventListener('click', (event) => {
    const toggle = event.target.closest('[data-theme-toggle]');

    if (!toggle) {
        return;
    }

    const isDark = ! document.documentElement.classList.contains('dark');

    applyTheme(isDark);

    try {
        localStorage.setItem(THEME_KEY, isDark ? 'dark' : 'light');
    } catch {
        // Storage can be unavailable in private browsing; the theme still applies for this page.
    }
});

document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') {
        return;
    }

    const openDetails = Array.from(document.querySelectorAll('details[data-close-on-escape][open]'));

    if (openDetails.length === 0) {
        return;
    }

    event.preventDefault();

    openDetails.forEach((details) => {
        details.open = false;
    });
});

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-auto-filter]').forEach((form) => {
        let timer = null;

        const submit = () => form.requestSubmit();

        form.querySelectorAll('select, input[type="checkbox"]').forEach((field) => {
            field.addEventListener('change', submit);
        });

        const search = form.querySelector('input[type="search"]');

        if (search) {
            search.addEventListener('input', () => {
                window.clearTimeout(timer);
                timer = window.setTimeout(submit, 400);
            });
        }
    });

    document.addEventListener('click', (event) => {
        document.querySelectorAll('[data-role-picker][open], [data-duty-switcher][open]').forEach((picker) => {
            if (! picker.contains(event.target)) {
                picker.removeAttribute('open');
            }
        });
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') {
            return;
        }

        document.querySelectorAll('[data-role-picker][open], [data-duty-switcher][open]').forEach((picker) => {
            picker.removeAttribute('open');
        });
    });

    initDirectUploads();

    document.querySelectorAll('[data-fund-transfer-method]').forEach((select) => {
        const form = select.closest('form');
        const wrapper = form?.querySelector('[data-fund-transfer-receipt]');
        const input = wrapper?.querySelector('input[type="file"]');

        if (! wrapper || ! input) {
            return;
        }

        const syncReceiptField = () => {
            const showReceipt = select.value === 'bank_transfer';

            wrapper.hidden = ! showReceipt;
            input.disabled = ! showReceipt;

            if (showReceipt) {
                return;
            }

            resetDirectUpload(input);
        };

        select.addEventListener('change', syncReceiptField);
        syncReceiptField();
    });

    document.querySelectorAll('[data-fund-transfer-activity]').forEach((select) => {
        const form = select.closest('form');
        const recipient = form?.querySelector('[data-fund-transfer-recipient]');

        if (! recipient) {
            return;
        }

        const options = Array.from(recipient.options);

        const syncRecipients = () => {
            const activityId = select.value;

            options.forEach((option) => {
                if (option.value === '') {
                    return;
                }

                const activityIds = (option.dataset.activityIds ?? '')
                    .split(',')
                    .filter((id) => id !== '');

                const matches = activityId === ''
                    ? activityIds.length === 0
                    : activityIds.includes(activityId);

                option.hidden = ! matches;
                option.disabled = ! matches;
            });

            if (recipient.selectedOptions[0]?.disabled) {
                recipient.value = '';
            }
        };

        select.addEventListener('change', syncRecipients);
        syncRecipients();
    });

    document.querySelectorAll('[data-tabs]').forEach((group) => {
        const tabs = Array.from(group.querySelectorAll('[data-tab]'));
        const panels = Array.from(group.querySelectorAll('[data-panel]'));

        const selectTab = (name) => {
            tabs.forEach((tab) => {
                const isActive = tab.dataset.tab === name;

                tab.setAttribute('aria-selected', String(isActive));
                tab.tabIndex = isActive ? 0 : -1;
                tab.classList.toggle('tab-button-active', isActive);
            });

            panels.forEach((panel) => {
                panel.hidden = panel.dataset.panel !== name;
            });

            if (group.dataset.tabsTrackUrl === 'false') {
                return;
            }

            const url = new URL(window.location.href);
            url.searchParams.set('tab', name);
            window.history.replaceState(null, '', url);
        };

        tabs.forEach((tab, index) => {
            tab.addEventListener('click', () => selectTab(tab.dataset.tab));

            tab.addEventListener('keydown', (event) => {
                if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') {
                    return;
                }

                event.preventDefault();

                const offset = event.key === 'ArrowRight' ? 1 : -1;
                const nextTab = tabs[(index + offset + tabs.length) % tabs.length];

                nextTab.focus();
                selectTab(nextTab.dataset.tab);
            });
        });
    });

    document.querySelectorAll('[data-history-open]').forEach((button) => {
        const dialog = document.getElementById(button.dataset.historyOpen);

        if (! dialog) {
            return;
        }

        const close = () => {
            if (typeof dialog.close === 'function') {
                dialog.close();
            } else {
                dialog.removeAttribute('open');
            }
        };

        button.addEventListener('click', () => {
            if (typeof dialog.showModal === 'function') {
                dialog.showModal();
            } else {
                dialog.setAttribute('open', '');
            }
        });

        dialog.querySelectorAll('[data-history-close]').forEach((control) => {
            control.addEventListener('click', close);
        });

        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) {
                close();
            }
        });
    });

    document.querySelectorAll('[data-dialog-open]').forEach((trigger) => {
        const dialog = document.getElementById(trigger.dataset.dialogOpen);

        if (! (dialog instanceof HTMLDialogElement)) {
            return;
        }

        const open = () => {
            if (typeof dialog.showModal === 'function') {
                dialog.showModal();
            } else {
                dialog.setAttribute('open', '');
            }
        };

        trigger.addEventListener('click', open);

        dialog.querySelectorAll('[data-dialog-close]').forEach((control) => {
            control.addEventListener('click', () => dialog.close());
        });

        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) {
                dialog.close();
            }
        });

        if (dialog.hasAttribute('data-dialog-auto-open')) {
            open();
        }
    });

    document.querySelectorAll('[data-organiser-search]').forEach((input) => {
        const form = input.closest('form');
        const options = Array.from(form?.querySelectorAll('[data-organiser-option]') ?? []);

        input.addEventListener('input', () => {
            const query = input.value.trim().toLowerCase();

            options.forEach((option) => {
                option.hidden = query !== '' && ! (option.dataset.searchText ?? '').includes(query);
            });
        });
    });

    document.querySelectorAll('[data-organiser-picker]').forEach((picker) => {
        if (! (picker instanceof HTMLDetailsElement)) {
            return;
        }

        const summary = picker.querySelector('summary');

        const close = (restoreFocus = false) => {
            if (! picker.open) {
                return;
            }

            picker.open = false;

            if (restoreFocus) {
                summary?.focus();
            }
        };

        const onKeydown = (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                close(true);
            }
        };

        const onClick = (event) => {
            if (! picker.contains(event.target)) {
                close();
            }
        };

        picker.addEventListener('toggle', () => {
            if (picker.open) {
                document.addEventListener('keydown', onKeydown);
                document.addEventListener('click', onClick);
            } else {
                document.removeEventListener('keydown', onKeydown);
                document.removeEventListener('click', onClick);
            }
        });
    });

    document.querySelectorAll('[data-activity-form-mode]').forEach((trigger) => {
        trigger.addEventListener('click', () => {
            const form = document.getElementById('activity-form-fields');

            if (! form) {
                return;
            }

            const isEdit = trigger.dataset.activityFormMode === 'edit';
            const title = document.getElementById('activity-form-title');
            const submit = document.querySelector('button[form="activity-form-fields"]');
            const method = form.querySelector('input[name="_method"]');
            const modeInput = form.querySelector('input[name="_form_mode"]');
            const activityInput = form.querySelector('input[name="_activity_id"]');

            if (title) {
                title.textContent = isEdit ? 'Edit activity' : 'Add activity';
            }

            if (submit) {
                submit.textContent = isEdit ? 'Save changes' : 'Create activity';
            }

            if (modeInput) {
                modeInput.value = isEdit ? 'edit' : 'create';
            }

            if (activityInput) {
                activityInput.value = isEdit ? (trigger.dataset.activityId ?? '') : '';
            }

            if (isEdit) {
                form.action = trigger.dataset.action ?? form.action;

                if (! method) {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = '_method';
                    input.value = 'PATCH';
                    form.prepend(input);
                }
            } else {
                form.action = form.dataset.createAction ?? form.action;
                method?.remove();
            }

            const setField = (id, value) => {
                const field = document.getElementById(id);

                if (field) {
                    field.value = value;
                }
            };

            setField('name', isEdit ? (trigger.dataset.name ?? '') : '');
            setField('scheduled_at', isEdit ? (trigger.dataset.scheduledAt ?? '') : '');
            setField('budget_amount', isEdit ? (trigger.dataset.budget ?? '') : '');
            setField('agreed_amount', isEdit ? (trigger.dataset.agreed ?? '') : '');
            setField('notes', isEdit ? (trigger.dataset.notes ?? '') : '');

            const vendor = document.getElementById('vendor_id');

            if (vendor) {
                vendor.value = isEdit ? (trigger.dataset.vendorId ?? 'new') : 'new';
                vendor.dispatchEvent(new Event('change'));
            }

            const organiserIds = isEdit
                ? (trigger.dataset.organiserIds ?? '').split(',').filter((id) => id !== '').map(Number)
                : [];

            form.querySelectorAll('input[name="organiser_ids[]"]').forEach((checkbox) => {
                checkbox.checked = organiserIds.includes(Number(checkbox.value));
            });
        });
    });

    document.querySelectorAll('[data-allocation-type-form-mode]').forEach((trigger) => {
        trigger.addEventListener('click', () => {
            const form = document.getElementById('allocation-type-form-fields');

            if (! form) {
                return;
            }

            const isEdit = trigger.dataset.allocationTypeFormMode === 'edit';
            const title = document.getElementById('allocation-type-form-title');
            const submit = document.querySelector('button[form="allocation-type-form-fields"]');
            const method = form.querySelector('input[name="_method"]');
            const modeInput = form.querySelector('input[name="_form_mode"]');
            const allocationTypeInput = form.querySelector('input[name="_allocation_type_id"]');

            if (title) {
                title.textContent = isEdit ? 'Edit allocation type' : 'Add allocation type';
            }

            if (submit) {
                submit.textContent = isEdit ? 'Save changes' : 'Create allocation type';
            }

            if (modeInput) {
                modeInput.value = isEdit ? 'edit' : 'create';
            }

            if (allocationTypeInput) {
                allocationTypeInput.value = isEdit ? (trigger.dataset.allocationTypeId ?? '') : '';
            }

            if (isEdit) {
                form.action = trigger.dataset.action ?? form.action;

                if (! method) {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = '_method';
                    input.value = 'PATCH';
                    form.prepend(input);
                }
            } else {
                form.action = form.dataset.createAction ?? form.action;
                method?.remove();
            }

            const setField = (id, value) => {
                const field = document.getElementById(id);

                if (field) {
                    field.value = value;
                }
            };

            setField('name', isEdit ? (trigger.dataset.name ?? '') : '');
            setField('per_attendee_quantity', isEdit ? (trigger.dataset.perAttendee ?? '1') : '1');
        });
    });

    document.querySelectorAll('[data-export-trigger]').forEach((trigger) => {
        trigger.addEventListener('click', async (event) => {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                return;
            }

            event.preventDefault();

            if (trigger.dataset.exportBusy === 'true') {
                return;
            }

            const href = trigger.getAttribute('href');

            if (! href) {
                return;
            }

            const original = trigger.innerHTML;

            trigger.dataset.exportBusy = 'true';
            trigger.setAttribute('aria-busy', 'true');
            trigger.setAttribute('aria-disabled', 'true');
            trigger.classList.add('pointer-events-none', 'opacity-70');
            trigger.innerHTML = '<span class="submit-spinner" aria-hidden="true"></span> Exporting…';

            const showError = (message) => {
                trigger.parentElement?.querySelector('[data-export-error]')?.remove();

                const error = document.createElement('span');
                error.dataset.exportError = '';
                error.className = 'text-xs font-medium text-rose-600 dark:text-rose-300';
                error.textContent = message;
                trigger.after(error);

                window.setTimeout(() => error.remove(), 8000);
            };

            try {
                const response = await fetch(href);

                if (! response.ok) {
                    throw new Error(`Export failed with status ${response.status}`);
                }

                const blob = await response.blob();
                const disposition = response.headers.get('Content-Disposition') ?? '';
                const filename = disposition.match(/filename="?([^";]+)"?/i)?.[1] ?? 'participants-export.xlsx';
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');

                link.href = url;
                link.download = filename;
                document.body.appendChild(link);
                link.click();
                link.remove();
                URL.revokeObjectURL(url);
            } catch (error) {
                console.error(error);
                showError('The export could not be downloaded. Please try again.');
            } finally {
                trigger.innerHTML = original;
                trigger.dataset.exportBusy = 'false';
                trigger.removeAttribute('aria-busy');
                trigger.removeAttribute('aria-disabled');
                trigger.classList.remove('pointer-events-none', 'opacity-70');
            }
        });
    });

    const paymentDialog = document.getElementById('payment-detail');

    if (paymentDialog) {
        const editForm = document.getElementById('payment-edit-form');
        const removeSlipInput = editForm?.querySelector('[data-payment-remove-slip]') ?? null;
        const documentUploadForm = document.getElementById('payment-document-upload-form');
        const documentDeleteForm = document.getElementById('payment-document-delete-form');
        const tabs = Array.from(paymentDialog.querySelectorAll('[data-payment-form-tab]'));
        const panels = Array.from(paymentDialog.querySelectorAll('[data-payment-form-panel]'));
        const slipPanel = paymentDialog.querySelector('[data-payment-form-panel="slip"]');
        const slipImage = paymentDialog.querySelector('[data-payment-slip-image]');
        const slipPdf = paymentDialog.querySelector('[data-payment-slip-pdf]');
        const slipPdfStatus = paymentDialog.querySelector('[data-payment-slip-pdf-status]');
        const slipPdfPages = paymentDialog.querySelector('[data-payment-slip-pdf-pages]');
        const slipPreview = paymentDialog.querySelector('[data-payment-slip-preview]');
        const slipEmpty = paymentDialog.querySelector('[data-payment-slip-empty]');
        const slipEmptyTitle = paymentDialog.querySelector('[data-payment-slip-empty-title]');
        const slipEmptyHint = paymentDialog.querySelector('[data-payment-slip-empty-hint]');
        const slipMeta = paymentDialog.querySelector('[data-payment-slip-meta]');
        const slipName = paymentDialog.querySelector('[data-payment-slip-name]');
        const downloadLink = paymentDialog.querySelector('[data-payment-download]');
        const openOriginalLink = paymentDialog.querySelector('[data-payment-open-original]');
        const slipActions = paymentDialog.querySelector('[data-payment-slip-actions]');
        const slipUpload = paymentDialog.querySelector('[data-payment-slip-upload]');
        const slipInput = paymentDialog.querySelector('#edit-payment-slip');
        const slipSelected = paymentDialog.querySelector('[data-payment-slip-selected]');
        const slipPending = paymentDialog.querySelector('[data-payment-slip-pending-removal]');
        const slipKeep = paymentDialog.querySelector('[data-payment-slip-keep]');
        const slipChange = paymentDialog.querySelector('[data-payment-slip-change]');
        const slipRemove = paymentDialog.querySelector('[data-payment-slip-remove]');
        const documentList = paymentDialog.querySelector('[data-payment-document-list]');
        const documentEmpty = paymentDialog.querySelector('[data-payment-document-empty]');
        const documentUpload = paymentDialog.querySelector('[data-payment-document-upload]');
        const documentInput = paymentDialog.querySelector('#edit-payment-documents');
        const documentSelected = paymentDialog.querySelector('[data-payment-document-selected]');
        const defaultEmptyTitle = slipEmptyTitle.textContent;
        const defaultEmptyHint = slipEmptyHint.textContent;
        const deleteDialog = document.getElementById('payment-delete-confirm');
        const deleteForm = document.getElementById('payment-delete-form');
        const deleteSummary = deleteDialog?.querySelector('[data-payment-delete-summary]');

        let attachments = [];
        let activePaymentRow = null;
        let slip = { has: false, kind: 'image', name: '', url: '', pdfUrl: '', downloadUrl: '' };
        let stagedRemoval = false;
        let selectedFileUrl = null;
        let pdfSource = null;
        let pdfRenderToken = 0;
        let pdfLoadingTask = null;
        let pdfRendering = false;
        let pdfRendered = false;

        const setText = (selector, value) => {
            const element = paymentDialog.querySelector(selector);

            if (element) {
                element.textContent = value;
            }
        };

        const parseAttachments = (encoded) => {
            try {
                const parsed = JSON.parse(encoded || '[]');

                return Array.isArray(parsed) ? parsed : [];
            } catch {
                return [];
            }
        };

        const resetPdfPreview = () => {
            pdfRenderToken += 1;
            pdfSource = null;
            pdfRendering = false;
            pdfRendered = false;
            slipPdfPages.replaceChildren();
            slipPdfStatus.textContent = 'Loading PDF…';
            slipPdfStatus.hidden = true;

            if (pdfLoadingTask) {
                pdfLoadingTask.destroy().catch(() => {});
                pdfLoadingTask = null;
            }
        };

        const canRenderPdf = () => paymentDialog.open && ! slipPanel.hidden && ! slipPdf.hidden;

        const startPdfRenderIfNeeded = () => {
            if (pdfSource === null || pdfRendering || pdfRendered || ! canRenderPdf()) {
                return;
            }

            pdfRendering = true;
            const token = ++pdfRenderToken;
            const source = pdfSource;

            slipPdfStatus.textContent = 'Loading PDF…';
            slipPdfStatus.hidden = false;

            (async () => {
                const [pdfjs, worker] = await Promise.all([
                    import('pdfjs-dist'),
                    import('pdfjs-dist/build/pdf.worker.min.mjs?url'),
                ]);

                pdfjs.GlobalWorkerOptions.workerSrc = worker.default;

                const response = await fetch(source, { headers: { Accept: 'application/pdf' } });

                if (! response.ok) {
                    throw new Error('Unable to load the payment slip.');
                }

                const data = new Uint8Array(await response.arrayBuffer());

                if (token !== pdfRenderToken) {
                    return;
                }

                const loadingTask = pdfjs.getDocument({ data });
                pdfLoadingTask = loadingTask;
                const loadedDocument = await loadingTask.promise;

                if (token !== pdfRenderToken) {
                    loadingTask.destroy().catch(() => {});

                    return;
                }

                const width = Math.max(slipPdfPages.clientWidth, 240);
                const devicePixelRatio = window.devicePixelRatio || 1;

                for (let pageNumber = 1; pageNumber <= loadedDocument.numPages; pageNumber += 1) {
                    const page = await loadedDocument.getPage(pageNumber);

                    if (token !== pdfRenderToken) {
                        return;
                    }

                    const baseViewport = page.getViewport({ scale: 1 });
                    const viewport = page.getViewport({ scale: (width / baseViewport.width) * devicePixelRatio });
                    const canvas = document.createElement('canvas');

                    canvas.className = 'block h-auto w-full rounded-lg bg-white shadow-sm';
                    canvas.setAttribute('aria-label', `Payment slip page ${pageNumber}`);
                    canvas.width = Math.floor(viewport.width);
                    canvas.height = Math.floor(viewport.height);
                    slipPdfPages.append(canvas);

                    await page.render({ canvas, viewport }).promise;

                    if (token !== pdfRenderToken) {
                        return;
                    }
                }

                pdfRendering = false;
                pdfRendered = true;
                slipPdfStatus.hidden = true;
            })().catch((error) => {
                console.error('Payment slip PDF preview failed', error);

                if (token !== pdfRenderToken) {
                    return;
                }

                pdfRendering = false;
                pdfRendered = true;
                slipPdfPages.replaceChildren();
                slipPdfStatus.textContent = 'Could not preview this PDF. Use Open original instead.';
                slipPdfStatus.hidden = false;
            });
        };

        const setTab = (name) => {
            tabs.forEach((tab) => {
                const isActive = tab.dataset.paymentFormTab === name;

                tab.setAttribute('aria-selected', String(isActive));
                tab.classList.toggle('tab-button-active', isActive);
            });

            panels.forEach((panel) => {
                panel.hidden = panel.dataset.paymentFormPanel !== name;
            });

            if (name === 'slip') {
                startPdfRenderIfNeeded();
            }
        };

        const revokeSelectedFileUrl = () => {
            if (selectedFileUrl !== null) {
                URL.revokeObjectURL(selectedFileUrl);
                selectedFileUrl = null;
            }
        };

        const clearSelectedFile = () => {
            [slipInput, documentInput].forEach((input) => {
                if (input) {
                    input.value = '';
                    input.setCustomValidity('');
                    input.removeAttribute('aria-invalid');
                }
            });

            resetDirectUpload(slipInput);
            resetDirectUpload(documentInput);

            if (slipSelected) {
                slipSelected.hidden = true;
            }

            if (documentSelected) {
                documentSelected.hidden = true;
            }

            revokeSelectedFileUrl();
        };

        const clearMedia = () => {
            slipImage.removeAttribute('src');
            slipImage.hidden = true;
            slipPdf.hidden = true;
            slipPreview.hidden = true;
            resetPdfPreview();
        };

        const showMedia = (source, kind) => {
            slipPreview.hidden = false;

            if (kind === 'image') {
                slipPdf.hidden = true;
                slipImage.hidden = false;
                slipImage.src = source;

                return;
            }

            slipImage.hidden = true;
            slipImage.removeAttribute('src');
            slipPdf.hidden = false;
            pdfSource = source;
            pdfRendering = false;
            pdfRendered = false;
            slipPdfPages.replaceChildren();
            slipPdfStatus.textContent = 'Loading PDF…';
            slipPdfStatus.hidden = false;
            startPdfRenderIfNeeded();
        };

        const renderDocuments = () => {
            if (! documentList) {
                return;
            }

            documentList.replaceChildren();

            attachments.forEach((attachment) => {
                const row = document.createElement('div');

                row.className = 'flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-300/40 px-3 py-2 dark:border-white/10';

                const link = document.createElement('a');

                link.href = attachment.url;
                link.target = '_blank';
                link.rel = 'noopener';
                link.className = 'link text-sm';
                link.textContent = attachment.name;
                row.append(link);

                if (attachment.deleteUrl && documentDeleteForm) {
                    const remove = document.createElement('button');

                    remove.type = 'button';
                    remove.className = 'link text-xs text-rose-600 dark:text-rose-300';
                    remove.textContent = 'Remove';
                    remove.addEventListener('click', () => {
                        if (! window.confirm(`Remove ${attachment.name}?`)) {
                            return;
                        }

                        documentDeleteForm.action = attachment.deleteUrl;
                        documentDeleteForm.submit();
                    });
                    row.append(remove);
                }

                documentList.append(row);
            });

            if (documentEmpty) {
                documentEmpty.hidden = attachments.length > 0;
            }
        };

        const renderSlip = () => {
            if (removeSlipInput) {
                removeSlipInput.value = stagedRemoval ? '1' : '0';
            }

            const file = slipInput?.files[0] ?? documentInput?.files[0] ?? null;

            clearMedia();
            slipEmpty.hidden = true;
            slipMeta.hidden = true;

            if (slipActions) {
                slipActions.hidden = true;
            }

            if (slipUpload) {
                slipUpload.hidden = true;
            }

            if (documentUpload) {
                documentUpload.hidden = true;
            }

            if (slipSelected) {
                slipSelected.hidden = true;
            }

            if (documentSelected) {
                documentSelected.hidden = true;
            }

            if (slipPending) {
                slipPending.hidden = true;
            }

            if (slipKeep) {
                slipKeep.hidden = true;
            }

            renderDocuments();

            if (file) {
                const isHeic = /\.(heic|heif)$/i.test(file.name) || ['image/heic', 'image/heif'].includes(file.type);
                const isImage = file.type.startsWith('image/') || /\.(jpe?g|png|webp|gif)$/i.test(file.name);

                if (isHeic) {
                    slipEmpty.hidden = false;
                    slipEmptyTitle.textContent = 'HEIC image selected.';
                    slipEmptyHint.textContent = 'It will be converted to JPEG when you save.';
                } else {
                    showMedia(selectedFileUrl, isImage ? 'image' : 'pdf');
                }

                if (slipInput && slipSelected) {
                    const tooLarge = file.size > 5 * 1024 * 1024;

                    slipInput.setCustomValidity(tooLarge ? 'The payment slip must be 5 MB or smaller.' : '');
                    slipInput.setAttribute('aria-invalid', String(tooLarge));
                    slipSelected.textContent = tooLarge
                        ? `${file.name} is ${formatFileSize(file.size)}. Maximum allowed size is 5 MB.`
                        : `Selected: ${file.name} (${formatFileSize(file.size)})`;
                    slipSelected.classList.toggle('file-summary-error', tooLarge);
                    slipSelected.hidden = false;
                }

                if (documentInput && documentSelected) {
                    const files = Array.from(documentInput.files ?? []);
                    const tooLarge = files.some((selected) => selected.size > 5 * 1024 * 1024);

                    documentInput.setCustomValidity(tooLarge ? 'Each document must be 5 MB or smaller.' : '');
                    documentInput.setAttribute('aria-invalid', String(tooLarge));
                    documentSelected.textContent = tooLarge
                        ? 'One or more documents are larger than 5 MB.'
                        : files.length === 1
                            ? `Selected: ${files[0].name} (${formatFileSize(files[0].size)})`
                            : `${files.length} documents selected`;
                    documentSelected.hidden = false;
                    documentUpload.hidden = false;
                }

                if (slipPending) {
                    slipPending.textContent = slip.has
                        ? 'The current slip will be replaced when you save.'
                        : 'This slip will be uploaded when you save.';
                    slipPending.hidden = false;
                }

                if (slipUpload) {
                    slipUpload.hidden = false;
                }

                return;
            }

            if (slip.has && ! stagedRemoval) {
                showMedia(slip.kind === 'image' ? slip.url : slip.pdfUrl, slip.kind);
                slipMeta.hidden = false;
                slipName.textContent = slip.name;
                downloadLink.href = slip.downloadUrl;
                openOriginalLink.href = slip.url;

                if (slipActions) {
                    slipActions.hidden = false;
                }

                return;
            }

            slipEmpty.hidden = false;

            if (slip.has) {
                slipEmptyTitle.textContent = 'The current slip will be removed when you save.';
                slipEmptyHint.textContent = 'Choose a replacement file below, or save to remove it.';
            } else {
                slipEmptyTitle.textContent = defaultEmptyTitle;
                slipEmptyHint.textContent = defaultEmptyHint;
            }

            if (slipUpload) {
                slipUpload.hidden = false;
            }

            if (documentUpload) {
                documentUpload.hidden = false;
            }

            if (slipKeep) {
                slipKeep.hidden = ! slip.has;
            }

            if (slipPending) {
                slipPending.textContent = 'The current slip will be removed when you save.';
                slipPending.hidden = ! slip.has;
            }
        };

        const closePaymentDialog = () => {
            if (typeof paymentDialog.close === 'function') {
                paymentDialog.close();
            } else {
                paymentDialog.removeAttribute('open');
            }

            clearSelectedFile();
            clearMedia();
        };

        const openPaymentDialog = (row) => {
            const data = row.dataset;

            activePaymentRow = row;
            attachments = parseAttachments(data.paymentAttachments);
            const primaryAttachment = attachments[0] ?? null;

            setText('[data-payment-summary]', `${data.paymentAmount} on ${data.paymentDate}`);
            setText('[data-payment-field-added-by]', data.paymentAddedBy);
            setText('[data-payment-field-updated-by]', data.paymentUpdatedBy);
            setText('[data-payment-read-date]', data.paymentDate);
            setText('[data-payment-read-amount]', data.paymentAmount);
            setText('[data-payment-read-method]', data.paymentMethod);
            setText('[data-payment-read-type]', data.paymentType || '—');
            setText('[data-payment-read-note]', data.paymentNote || '—');

            slip = {
                has: primaryAttachment !== null,
                kind: primaryAttachment?.kind === 'image' ? 'image' : 'pdf',
                name: primaryAttachment?.name ?? '',
                url: primaryAttachment?.url ?? '',
                pdfUrl: primaryAttachment?.pdfUrl ?? '',
                downloadUrl: primaryAttachment?.downloadUrl ?? '',
            };

            stagedRemoval = data.paymentOldRemoveSlip === '1';
            clearSelectedFile();

            if (editForm) {
                editForm.action = paymentDialog.dataset.updateRouteTemplate.replace('__PAYMENT__', data.paymentId);
                editForm.querySelector('input[name="payment_id"]').value = data.paymentId;
                paymentDialog.querySelector('input[name="amount"]').value = data.paymentOldAmount || data.paymentRawAmount;
                paymentDialog.querySelector('select[name="method"]').value = data.paymentOldMethod || data.paymentMethodValue;
                paymentDialog.querySelector('input[name="paid_at"]').value = data.paymentOldDate || data.paymentRawDate;

                const typeInput = paymentDialog.querySelector('select[name="kind"]');

                if (typeInput) {
                    typeInput.value = data.paymentOldKind || data.paymentTypeValue;
                }

                const noteInput = paymentDialog.querySelector('input[name="note"]');

                if (noteInput) {
                    noteInput.value = data.paymentOldNote || data.paymentNote;
                }
            }

            if (documentUploadForm) {
                documentUploadForm.action = paymentDialog.dataset.documentUploadRouteTemplate;
                documentUploadForm.querySelector('input[name="expense_id"]').value = data.paymentId;
            }

            setTab(data.paymentErrorTab === 'slip' ? 'slip' : 'details');
            renderSlip();

            if (typeof paymentDialog.showModal === 'function') {
                paymentDialog.showModal();
            } else {
                paymentDialog.setAttribute('open', '');
            }

            startPdfRenderIfNeeded();
        };

        tabs.forEach((tab) => {
            tab.addEventListener('click', () => setTab(tab.dataset.paymentFormTab));
        });

        document.querySelectorAll('[data-payment-open]').forEach((row) => {
            row.addEventListener('click', (event) => {
                if (event.target.closest('a, button, input, select, textarea')) {
                    return;
                }

                openPaymentDialog(row);
            });

            row.addEventListener('keydown', (event) => {
                if (event.key !== 'Enter' && event.key !== ' ') {
                    return;
                }

                if (event.target.closest('a, button, input, select, textarea')) {
                    return;
                }

                event.preventDefault();
                openPaymentDialog(row);
            });

            if (row.dataset.paymentOpenError === '1') {
                openPaymentDialog(row);
            }
        });

        const closeDeleteDialog = () => {
            if (! deleteDialog) {
                return;
            }

            if (typeof deleteDialog.close === 'function') {
                deleteDialog.close();
            } else {
                deleteDialog.removeAttribute('open');
            }
        };

        const openDeleteDialog = (row) => {
            if (! deleteDialog || ! deleteForm || ! deleteSummary) {
                return;
            }

            deleteForm.action = deleteDialog.dataset.deleteRouteTemplate.replace('__PAYMENT__', row.dataset.paymentId);
            deleteSummary.textContent = `${row.dataset.paymentAmount} on ${row.dataset.paymentDate}`;

            if (typeof deleteDialog.showModal === 'function') {
                deleteDialog.showModal();
            } else {
                deleteDialog.setAttribute('open', '');
            }
        };

        document.querySelectorAll('[data-payment-delete]').forEach((button) => {
            button.addEventListener('click', (event) => {
                event.preventDefault();
                event.stopPropagation();

                const row = button.closest('[data-payment-open]');

                if (row) {
                    openDeleteDialog(row);
                }
            });
        });

        paymentDialog.querySelector('[data-payment-delete-open]')?.addEventListener('click', () => {
            if (activePaymentRow) {
                openDeleteDialog(activePaymentRow);
            }
        });

        deleteDialog?.querySelectorAll('[data-payment-delete-cancel]').forEach((control) => {
            control.addEventListener('click', closeDeleteDialog);
        });

        deleteDialog?.addEventListener('click', (event) => {
            if (event.target === deleteDialog) {
                closeDeleteDialog();
            }
        });

        slipChange?.addEventListener('click', () => {
            if (slipInput) {
                stagedRemoval = true;
                clearSelectedFile();
                renderSlip();
                slipInput.focus();

                return;
            }

            if (documentInput && documentUpload) {
                documentUpload.hidden = false;
                documentInput.focus();
            }
        });

        slipRemove?.addEventListener('click', () => {
            stagedRemoval = true;
            clearSelectedFile();
            renderSlip();
        });

        slipKeep?.addEventListener('click', () => {
            stagedRemoval = false;
            clearSelectedFile();
            renderSlip();
        });

        slipInput?.addEventListener('change', () => {
            revokeSelectedFileUrl();

            const file = slipInput.files[0] ?? null;

            if (file) {
                selectedFileUrl = URL.createObjectURL(file);
            }

            renderSlip();
        });

        documentInput?.addEventListener('change', () => {
            revokeSelectedFileUrl();

            const file = documentInput.files[0] ?? null;

            if (file) {
                selectedFileUrl = URL.createObjectURL(file);
            }

            if (documentUpload) {
                documentUpload.hidden = false;
            }

            renderSlip();
        });

        paymentDialog.querySelectorAll('[data-payment-close]').forEach((control) => {
            control.addEventListener('click', closePaymentDialog);
        });

        paymentDialog.addEventListener('click', (event) => {
            if (event.target === paymentDialog) {
                closePaymentDialog();
            }
        });
    }

    const ticketResendDialog = document.getElementById('ticket-resend-confirm');

    if (ticketResendDialog) {
        const form = ticketResendDialog.querySelector('form');
        const emailInput = ticketResendDialog.querySelector('input[name="email"]');
        const summary = ticketResendDialog.querySelector('[data-ticket-resend-summary]');

        const close = () => {
            if (typeof ticketResendDialog.close === 'function') {
                ticketResendDialog.close();
            } else {
                ticketResendDialog.removeAttribute('open');
            }
        };

        ticketResendDialog.querySelectorAll('[data-ticket-resend-cancel]').forEach((control) => {
            control.addEventListener('click', close);
        });

        ticketResendDialog.addEventListener('click', (event) => {
            if (event.target === ticketResendDialog) {
                close();
            }
        });

        document.querySelectorAll('[data-ticket-resend]').forEach((button) => {
            button.addEventListener('click', () => {
                form.action = ticketResendDialog.dataset.resendRouteTemplate.replace('__TICKET__', button.dataset.ticketNumber);
                emailInput.value = button.dataset.ticketEmail ?? '';
                summary.textContent = button.dataset.ticketNumber;

                if (typeof ticketResendDialog.showModal === 'function') {
                    ticketResendDialog.showModal();
                } else {
                    ticketResendDialog.setAttribute('open', '');
                }
            });
        });
    }

    const ticketDeactivateDialog = document.getElementById('ticket-deactivate-confirm');

    if (ticketDeactivateDialog) {
        const form = document.getElementById('ticket-deactivate-form');
        const summary = ticketDeactivateDialog.querySelector('[data-ticket-deactivate-summary]');

        const close = () => {
            if (typeof ticketDeactivateDialog.close === 'function') {
                ticketDeactivateDialog.close();
            } else {
                ticketDeactivateDialog.removeAttribute('open');
            }
        };

        ticketDeactivateDialog.querySelectorAll('[data-ticket-deactivate-cancel]').forEach((control) => {
            control.addEventListener('click', close);
        });

        ticketDeactivateDialog.addEventListener('click', (event) => {
            if (event.target === ticketDeactivateDialog) {
                close();
            }
        });

        document.querySelectorAll('[data-ticket-deactivate]').forEach((button) => {
            button.addEventListener('click', () => {
                form.action = ticketDeactivateDialog.dataset.deactivateRouteTemplate.replace('__TICKET__', button.dataset.ticketNumber);
                summary.textContent = button.dataset.ticketNumber;

                if (typeof ticketDeactivateDialog.showModal === 'function') {
                    ticketDeactivateDialog.showModal();
                } else {
                    ticketDeactivateDialog.setAttribute('open', '');
                }
            });
        });
    }

    document.querySelectorAll('[data-attendance-select]').forEach((select) => {
        select.addEventListener('change', () => select.form?.requestSubmit());
    });

    document.querySelectorAll('[data-open-tab]').forEach((link) => {
        link.addEventListener('click', (event) => {
            const tab = link.closest('[data-tabs]')?.querySelector(`[data-tab="${link.dataset.openTab}"]`);

            if (! tab) {
                return;
            }

            event.preventDefault();
            tab.click();
            tab.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    });
});

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-slide-over-open]').forEach((trigger) => {
        const panel = document.getElementById(trigger.dataset.slideOverOpen);

        if (! (panel instanceof HTMLDialogElement)) {
            return;
        }

        let lastFocused = null;
        let closeTimer = null;

        const focusTarget = () => panel.querySelector('[data-slide-over-close]')
            ?? panel.querySelector('a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])');

        const restoreFocus = () => {
            if (lastFocused instanceof HTMLElement) {
                lastFocused.focus({ preventScroll: true });
            }
        };

        const open = () => {
            if (panel.open) {
                return;
            }

            lastFocused = document.activeElement;
            window.clearTimeout(closeTimer);

            if (typeof panel.showModal === 'function') {
                panel.showModal();
            } else {
                panel.setAttribute('open', '');
            }

            panel.dataset.open = 'true';

            window.requestAnimationFrame(() => focusTarget()?.focus({ preventScroll: true }));
        };

        const finishClose = () => {
            if (typeof panel.close === 'function' && panel.open) {
                panel.close();
            } else if (typeof panel.close !== 'function') {
                panel.removeAttribute('open');
            }

            panel.dataset.open = 'false';
            restoreFocus();
        };

        const close = () => {
            if (! panel.open) {
                return;
            }

            panel.dataset.open = 'false';
            closeTimer = window.setTimeout(finishClose, 200);
        };

        trigger.addEventListener('click', open);

        if (trigger.hasAttribute('data-slide-over-row')) {
            trigger.addEventListener('keydown', (event) => {
                if (event.key !== 'Enter' && event.key !== ' ') {
                    return;
                }

                event.preventDefault();
                open();
            });
        }

        panel.querySelectorAll('[data-slide-over-close]').forEach((button) => {
            button.addEventListener('click', close);
        });

        panel.addEventListener('click', (event) => {
            if (event.target === panel) {
                close();
            }
        });

        panel.addEventListener('cancel', () => {
            panel.dataset.open = 'false';
            restoreFocus();
        });

        panel.addEventListener('close', () => {
            panel.dataset.open = 'false';
            restoreFocus();
        });

        if (panel.hasAttribute('data-slide-over-auto-open')) {
            open();
        }
    });

    if (document.querySelector('[data-import-running]')) {
        window.setTimeout(() => window.location.reload(), 5000);
    }
});

document.addEventListener('DOMContentLoaded', () => {
    const drawer = document.querySelector('[data-sidebar-drawer]');

    if (! drawer) {
        return;
    }

    const panel = drawer.querySelector('[data-sidebar-panel]');
    const toggles = Array.from(document.querySelectorAll('[data-sidebar-toggle]'));
    const closeButtons = Array.from(drawer.querySelectorAll('[data-sidebar-close]'));
    const backdrop = drawer.querySelector('[data-sidebar-backdrop]');
    const desktopQuery = window.matchMedia('(min-width: 1024px)');
    let lastFocused = null;
    let closeTimer = null;

    const isOpen = () => drawer.dataset.open === 'true';

    const setExpanded = (expanded) => {
        toggles.forEach((toggle) => toggle.setAttribute('aria-expanded', String(expanded)));
    };

    const open = () => {
        if (isOpen()) {
            return;
        }

        lastFocused = document.activeElement;
        window.clearTimeout(closeTimer);
        drawer.dataset.open = 'true';
        drawer.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
        setExpanded(true);

        window.requestAnimationFrame(() => {
            panel?.classList.remove('-translate-x-full');
            panel?.classList.add('translate-x-0');
        });

        const focusTarget = panel?.querySelector('[data-sidebar-close]')
            ?? panel?.querySelector('a[href], button, [tabindex]:not([tabindex="-1"])');

        focusTarget?.focus({ preventScroll: true });
    };

    const close = () => {
        if (! isOpen()) {
            return;
        }

        drawer.dataset.open = 'false';
        panel?.classList.add('-translate-x-full');
        panel?.classList.remove('translate-x-0');
        document.body.classList.remove('overflow-hidden');
        setExpanded(false);

        closeTimer = window.setTimeout(() => {
            if (drawer.dataset.open !== 'true') {
                drawer.classList.add('hidden');
            }
        }, 220);

        if (lastFocused instanceof HTMLElement) {
            lastFocused.focus({ preventScroll: true });
        }
    };

    toggles.forEach((toggle) => {
        toggle.addEventListener('click', () => (isOpen() ? close() : open()));
    });

    closeButtons.forEach((button) => button.addEventListener('click', close));
    backdrop?.addEventListener('click', close);

    drawer.querySelectorAll('a[href]').forEach((link) => {
        link.addEventListener('click', close);
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && isOpen()) {
            close();
        }
    });

    drawer.addEventListener('keydown', (event) => {
        if (event.key !== 'Tab' || ! isOpen() || ! panel) {
            return;
        }

        const focusables = Array.from(panel.querySelectorAll('a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])'))
            .filter((element) => element.offsetParent !== null);

        if (focusables.length === 0) {
            return;
        }

        const first = focusables[0];
        const last = focusables[focusables.length - 1];

        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (! event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    });

    desktopQuery.addEventListener('change', (event) => {
        if (event.matches) {
            close();
        }
    });
});

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-qr-open]').forEach((trigger) => {
        const dialog = document.getElementById(trigger.dataset.qrOpen);

        if (! (dialog instanceof HTMLDialogElement)) {
            return;
        }

        const video = dialog.querySelector('[data-qr-video]');
        const errorBox = dialog.querySelector('[data-qr-error]');
        const ticketInput = document.querySelector('[data-counter-ticket-input]');
        let scanner = null;

        const showError = (message) => {
            if (! errorBox) {
                return;
            }

            errorBox.textContent = message;
            errorBox.classList.remove('hidden');
        };

        const stopScanner = () => {
            scanner?.stop();
            scanner?.destroy();
            scanner = null;
        };

        const extractTicketNumber = (text) => {
            try {
                const url = new URL(text);
                const match = url.pathname.match(/\/tickets\/([^/]+)\/verify/);

                if (match) {
                    return decodeURIComponent(match[1]);
                }
            } catch {
                // Not a URL, so treat the scanned text as the ticket number.
            }

            return text.trim();
        };

        const handleScan = (result) => {
            const text = typeof result === 'string' ? result : result?.data;

            if (! text) {
                return;
            }

            stopScanner();
            dialog.close();

            if (ticketInput) {
                ticketInput.value = extractTicketNumber(text);
                ticketInput.form?.requestSubmit();
            }
        };

        trigger.addEventListener('click', async () => {
            errorBox?.classList.add('hidden');

            if (! video) {
                return;
            }

            dialog.showModal();

            try {
                const { default: QrScanner } = await import('qr-scanner');

                if (! dialog.open) {
                    return;
                }

                scanner = new QrScanner(video, handleScan, {
                    highlightScanRegion: true,
                    returnDetailedScanResult: true,
                });

                await scanner.start();
            } catch (error) {
                console.error(error);
                showError('The camera could not be started. Allow camera access and try again.');
            }
        });

        dialog.querySelectorAll('[data-qr-close]').forEach((button) => {
            button.addEventListener('click', () => dialog.close());
        });

        dialog.addEventListener('close', stopScanner);
        dialog.addEventListener('cancel', stopScanner);

        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) {
                dialog.close();
            }
        });
    });
});
