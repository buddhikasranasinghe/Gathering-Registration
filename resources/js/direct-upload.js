const TONES = {
    neutral: ['text-slate-500', 'dark:text-slate-400'],
    pending: ['text-violet-700', 'dark:text-violet-300'],
    success: ['text-emerald-700', 'dark:text-emerald-300'],
    error: ['text-rose-600', 'dark:text-rose-300'],
};

const states = new WeakMap();

const generations = new WeakMap();

const ABORTED = Symbol('upload-aborted');

const stateFor = (input) => {
    let entries = states.get(input);

    if (! entries) {
        entries = [];
        states.set(input, entries);
    }

    return entries;
};

const bumpGeneration = (input) => {
    const generation = (generations.get(input) ?? 0) + 1;
    generations.set(input, generation);

    return generation;
};

const isCurrentGeneration = (input, generation) => generations.get(input) === generation;

const cancelEntry = (entry) => {
    entry.xhr?.abort();
    entry.xhr = null;
};

const cancelAll = (input) => {
    stateFor(input).forEach(cancelEntry);
};

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

const numberFrom = (value, fallback) => {
    const number = Number(value);

    return Number.isFinite(number) && number > 0 ? number : fallback;
};

const keyInputFor = (input) => {
    const id = input.dataset.uploadKeyInput;

    return id ? document.getElementById(id) : null;
};

const statusFor = (input) => {
    const id = input.dataset.uploadStatus;

    return id ? document.getElementById(id) : null;
};

const wrapperFor = (input) => input.closest('[data-file-upload]');

const dropzoneFor = (input) => wrapperFor(input)?.querySelector('[data-upload-dropzone]') ?? null;

const listFor = (input) => wrapperFor(input)?.querySelector('[data-upload-list]') ?? null;

const hiddenFor = (input) => wrapperFor(input)?.querySelector('[data-upload-hidden]') ?? null;

const templateFor = (input) => wrapperFor(input)?.querySelector('[data-upload-item-template]') ?? null;

const isDirect = (input) => Boolean(input.dataset.uploadUrl);

const isMultiple = (input) => input.dataset.uploadMultiple === 'true';

const existingKeyFor = (input) => keyInputFor(input)?.value
    || hiddenFor(input)?.querySelector('[data-upload-existing-value]')?.value
    || '';

const submitButtonsFor = (form) => {
    const buttons = new Set(
        form.querySelectorAll('button[type="submit"], input[type="submit"]'),
    );

    if (form.id) {
        document
            .querySelectorAll(`button[type="submit"][form="${CSS.escape(form.id)}"], input[type="submit"][form="${CSS.escape(form.id)}"]`)
            .forEach((button) => buttons.add(button));
    }

    return [...buttons];
};

const setStatus = (input, message, tone = 'neutral') => {
    const status = statusFor(input);

    if (! status) {
        return;
    }

    status.hidden = message === '';
    status.textContent = message;

    Object.entries(TONES).forEach(([name, classNames]) => {
        classNames.forEach((className) => {
            status.classList.toggle(className, name === tone);
        });
    });
};

/**
 * Keeps the form's submit buttons disabled until every selected file has been
 * uploaded and its storage key is ready to submit.
 */
const syncSubmitState = (input) => {
    const form = input.form;

    if (! (form instanceof HTMLFormElement)) {
        return;
    }

    const pending = isUploadPending(form);

    form.dataset.uploadPending = pending ? 'true' : 'false';

    submitButtonsFor(form).forEach((button) => {
        if (pending) {
            if (button.dataset.uploadWasDisabled === undefined) {
                button.dataset.uploadWasDisabled = String(button.disabled);
            }

            button.disabled = true;
            button.setAttribute('aria-disabled', 'true');

            return;
        }

        if (button.dataset.uploadWasDisabled !== undefined) {
            button.disabled = button.dataset.uploadWasDisabled === 'true';
            delete button.dataset.uploadWasDisabled;
        }

        button.removeAttribute('aria-disabled');
    });
};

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

const isImage = (file) => file.type.startsWith('image/')
    || /\.(jpe?g|png|heic|heif)$/i.test(file.name);

const messageFrom = (payload, fallback) => {
    const errors = payload?.errors ?? {};

    return errors.filename?.[0] ?? errors.size?.[0] ?? fallback;
};

const requestPresignedUrl = async (input, file) => {
    const response = await fetch(input.dataset.uploadUrl, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
        },
        body: JSON.stringify({
            filename: file.name,
            size: file.size,
        }),
    });

    if (! response.ok) {
        const payload = await response.json().catch(() => null);

        throw new Error(messageFrom(payload, 'The file could not be uploaded. Please try again.'));
    }

    return response.json();
};

const putFile = (entry, presigned) => new Promise((resolve, reject) => {
    const request = new XMLHttpRequest();

    cancelEntry(entry);
    entry.xhr = request;

    request.open('PUT', presigned.url, true);

    Object.entries(presigned.headers ?? {}).forEach(([name, value]) => {
        if (name.toLowerCase() !== 'host') {
            request.setRequestHeader(name, value);
        }
    });

    // Only the local fallback route needs the CSRF token; adding it to a bucket
    // request would force an extra CORS preflight header.
    if (new URL(presigned.url, window.location.href).origin === window.location.origin) {
        request.setRequestHeader('X-CSRF-TOKEN', csrfToken());
    }

    request.upload.addEventListener('progress', (event) => {
        if (event.lengthComputable) {
            entry.progress = Math.round((event.loaded / event.total) * 100);
            entry.onProgress?.(entry);
        }
    });

    request.addEventListener('load', () => {
        entry.xhr = null;

        if (request.status >= 200 && request.status < 300) {
            resolve();

            return;
        }

        reject(new Error('The file could not be uploaded. Please try again.'));
    });
    request.addEventListener('error', () => {
        entry.xhr = null;
        reject(new Error('The file could not be uploaded. Check your connection and try again.'));
    });
    request.addEventListener('abort', () => {
        entry.xhr = null;
        reject(ABORTED);
    });

    request.send(entry.file);
});

const uploadEntry = async (input, entry, generation) => {
    entry.status = 'pending';
    entry.progress = 0;
    entry.error = null;
    render(input);

    try {
        const presigned = await requestPresignedUrl(input, entry.file);

        if (! isCurrentGeneration(input, generation)) {
            return;
        }

        entry.onProgress = () => render(input);

        await putFile(entry, presigned);

        if (! isCurrentGeneration(input, generation)) {
            return;
        }

        entry.key = presigned.key;
        entry.status = 'uploaded';
        render(input);
    } catch (error) {
        if (error === ABORTED || ! isCurrentGeneration(input, generation)) {
            return;
        }

        const entries = stateFor(input);
        const index = entries.indexOf(entry);

        if (index >= 0) {
            entries.splice(index, 1);
        }

        removeFileFromInput(input, entry.file);
        render(input);
        setStatus(input, error instanceof Error ? error.message : 'The file could not be uploaded.', 'error');
    } finally {
        syncSubmitState(input);
    }
};

const setInputFiles = (input, files) => {
    const data = new DataTransfer();

    files.forEach((file) => data.items.add(file));

    input.files = data.files;
};

const sameFile = (first, second) => first === second
    || (first.name === second.name
        && first.size === second.size
        && first.lastModified === second.lastModified);

const removeFileFromInput = (input, file) => {
    setInputFiles(
        input,
        Array.from(input.files ?? []).filter((candidate) => ! sameFile(candidate, file)),
    );
};

const acceptedExtensions = (input) => (input.accept ?? '')
    .split(',')
    .map((value) => value.trim().toLowerCase())
    .filter((value) => value.startsWith('.'));

const validationError = (input, file) => {
    const maxBytes = numberFrom(input.dataset.maxBytes, 5 * 1024 * 1024);

    if (file.size > maxBytes) {
        return `${file.name} is larger than 5 MB.`;
    }

    const extensions = acceptedExtensions(input);

    if (extensions.length > 0) {
        const extension = `.${file.name.split('.').pop()?.toLowerCase() ?? ''}`;

        if (! extensions.includes(extension)) {
            return `${file.name} is not a supported file type.`;
        }
    }

    return null;
};

const trimToMaxFiles = (input, entries) => {
    const maxFiles = numberFrom(input.dataset.maxFiles, isMultiple(input) ? Number.MAX_SAFE_INTEGER : 1);

    if (entries.length <= maxFiles) {
        return entries;
    }

    return entries.slice(0, maxFiles);
};

const handleSelection = (input) => {
    if (! isDirect(input)) {
        const files = Array.from(input.files ?? []);
        const entries = stateFor(input);

        entries.forEach(cancelEntry);
        entries.length = 0;
        entries.push(...trimToMaxFiles(input, files.map((file) => ({
            file,
            key: null,
            name: file.name,
            status: 'local',
            progress: 0,
            xhr: null,
            error: null,
            onProgress: null,
        }))));

        setInputFiles(input, entries.map((entry) => entry.file));
        render(input);
        syncSubmitState(input);

        return;
    }

    const files = Array.from(input.files ?? []);
    const entries = stateFor(input);
    const next = [];
    const errors = [];

    files.forEach((file) => {
        const existing = entries.find((entry) => sameFile(entry.file, file));

        if (existing) {
            next.push(existing);

            return;
        }

        const error = validationError(input, file);

        if (error !== null) {
            errors.push(error);

            return;
        }

        next.push({
            file,
            key: null,
            name: file.name,
            status: 'pending',
            progress: 0,
            xhr: null,
            error: null,
            onProgress: null,
        });
    });

    const kept = trimToMaxFiles(input, next);

    if (kept.length < next.length) {
        errors.push(`You can upload up to ${numberFrom(input.dataset.maxFiles, 1)} files at a time.`);
    }

    entries.forEach((entry) => {
        if (! kept.includes(entry)) {
            cancelEntry(entry);
        }
    });

    entries.length = 0;
    entries.push(...kept);

    if (kept.length !== files.length) {
        setInputFiles(input, kept.map((entry) => entry.file));
    }

    render(input);

    if (errors.length > 0) {
        setStatus(input, errors.join(' '), 'error');
    }

    const generation = bumpGeneration(input);

    kept
        .filter((entry) => entry.status === 'pending' && entry.key === null)
        .forEach((entry) => uploadEntry(input, entry, generation));

    syncSubmitState(input);
};

const removeEntry = (input, entry) => {
    cancelEntry(entry);

    const entries = stateFor(input).filter((candidate) => candidate !== entry);

    states.set(input, entries);
    setInputFiles(input, entries.map((candidate) => candidate.file));
    render(input);
    syncSubmitState(input);
    input.dispatchEvent(new Event('change', { bubbles: true }));
};

const renderHiddenFields = (input) => {
    const hidden = hiddenFor(input);

    if (! hidden) {
        return;
    }

    hidden.querySelectorAll('[data-upload-generated], [data-upload-existing-value]').forEach((field) => field.remove());

    const keyInput = keyInputFor(input);

    if (keyInput) {
        const entry = stateFor(input).find((candidate) => candidate.key !== null);

        keyInput.value = entry?.key ?? '';

        return;
    }

    const keyName = input.dataset.uploadKeyName;
    const nameName = input.dataset.uploadNameName;
    const form = input.dataset.uploadForm || null;

    stateFor(input)
        .filter((entry) => entry.key !== null)
        .forEach((entry) => {
            if (keyName) {
                hidden.append(hiddenField(fieldName(keyName, isMultiple(input)), entry.key, form));
            }

            if (nameName) {
                hidden.append(hiddenField(fieldName(nameName, isMultiple(input)), entry.name, form));
            }
        });
};

const fieldName = (name, multiple) => (multiple && ! name.endsWith('[]') ? `${name}[]` : name);

const hiddenField = (name, value, form) => {
    const field = document.createElement('input');

    field.type = 'hidden';
    field.name = name;
    field.value = value;
    field.dataset.uploadGenerated = 'true';

    if (form) {
        field.setAttribute('form', form);
    }

    return field;
};

const renderItem = (input, entry, template) => {
    const item = template.content.firstElementChild.cloneNode(true);
    const name = item.querySelector('[data-upload-item-name]');
    const meta = item.querySelector('[data-upload-item-meta]');
    const imageIcon = item.querySelector('[data-upload-item-icon="image"]');
    const fileIcon = item.querySelector('[data-upload-item-icon="file"]');
    const remove = item.querySelector('[data-upload-item-remove]');

    name.textContent = entry.name;

    if (isImage(entry.file)) {
        imageIcon?.classList.remove('hidden');
        fileIcon?.classList.add('hidden');
    }

    if (entry.status === 'pending') {
        meta.textContent = `Uploading… ${entry.progress}%`;
    } else if (entry.status === 'error') {
        meta.textContent = entry.error ?? 'The file could not be uploaded.';
        meta.classList.add('text-rose-600', 'dark:text-rose-300');
    } else {
        meta.textContent = formatFileSize(entry.file.size);
    }

    remove.addEventListener('click', (event) => {
        event.preventDefault();
        removeEntry(input, entry);
    });

    return item;
};

const render = (input) => {
    const list = listFor(input);
    const template = templateFor(input);

    if (! list || ! template) {
        return;
    }

    list.replaceChildren();
    stateFor(input).forEach((entry) => list.append(renderItem(input, entry, template)));
    list.hidden = stateFor(input).length === 0;

    const dropzone = dropzoneFor(input);

    if (dropzone) {
        dropzone.hidden = isMultiple(input) ? false : stateFor(input).length > 0;
    }

    renderHiddenFields(input);

    const entries = stateFor(input);

    if (entries.some((entry) => entry.status === 'pending')) {
        setStatus(input, 'Uploading… Save unlocks when it finishes.', 'pending');
    } else if (entries.length > 0 && entries.every((entry) => entry.status === 'uploaded')) {
        setStatus(input, 'Uploaded. Save to attach it.', 'success');
    } else if (entries.length === 0 && existingKeyFor(input) !== '') {
        setStatus(input, 'This file is already uploaded. Save to attach it.', 'success');
    } else {
        setStatus(input, '');
    }
};

export const isUploadPending = (form) => {
    if (! (form instanceof HTMLFormElement)) {
        return false;
    }

    return directUploadInputsFor(form).some((input) =>
        stateFor(input).some((entry) => entry.status === 'pending' && entry.key === null));
};

/**
 * Tells the person why the form did not submit when they try again while an
 * upload is still running.
 */
export const announcePendingUpload = (form) => {
    if (! (form instanceof HTMLFormElement)) {
        return;
    }

    directUploadInputsFor(form).forEach((input) => {
        if (stateFor(input).some((entry) => entry.status === 'pending' && entry.key === null)) {
            setStatus(input, 'Please wait for the file upload to finish.', 'pending');
        }
    });
};

export const resetDirectUpload = (input) => {
    if (! (input instanceof HTMLInputElement)) {
        return;
    }

    cancelAll(input);
    stateFor(input).length = 0;
    bumpGeneration(input);

    input.value = '';

    const keyInput = keyInputFor(input);

    if (keyInput) {
        keyInput.value = '';
    }

    hiddenFor(input)?.replaceChildren();
    listFor(input)?.replaceChildren();

    const list = listFor(input);
    const dropzone = dropzoneFor(input);

    if (list) {
        list.hidden = true;
    }

    if (dropzone) {
        dropzone.hidden = false;
    }

    setStatus(input, '');
    syncSubmitState(input);
};

const directUploadInputsFor = (form) => {
    const inputs = Array.from(form.querySelectorAll('input[type="file"][data-direct-upload]'));

    if (form.id) {
        inputs.push(
            ...document.querySelectorAll(`input[type="file"][data-direct-upload][form="${CSS.escape(form.id)}"]`),
        );
    }

    return inputs;
};

const wireDropzone = (input) => {
    const dropzone = dropzoneFor(input);
    const choose = wrapperFor(input)?.querySelector('[data-upload-choose]');

    if (! dropzone) {
        return;
    }

    choose?.addEventListener('click', (event) => {
        event.preventDefault();
        event.stopPropagation();
        input.click();
    });

    dropzone.addEventListener('click', () => {
        if (! input.disabled) {
            input.click();
        }
    });

    dropzone.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            input.click();
        }
    });

    ['dragenter', 'dragover'].forEach((name) => {
        dropzone.addEventListener(name, (event) => {
            event.preventDefault();
            dropzone.classList.add('border-violet-400/80', 'bg-violet-500/10');
        });
    });

    ['dragleave', 'dragend'].forEach((name) => {
        dropzone.addEventListener(name, () => {
            dropzone.classList.remove('border-violet-400/80', 'bg-violet-500/10');
        });
    });

    dropzone.addEventListener('drop', (event) => {
        event.preventDefault();
        dropzone.classList.remove('border-violet-400/80', 'bg-violet-500/10');

        if (input.disabled) {
            return;
        }

        const files = Array.from(event.dataTransfer?.files ?? []);

        if (files.length === 0) {
            return;
        }

        setInputFiles(input, files);
        handleSelection(input);
    });
};

export const initDirectUploads = () => {
    document.querySelectorAll('[data-file-upload]').forEach((wrapper) => {
        const input = wrapper.querySelector('[data-file-input]');

        if (! (input instanceof HTMLInputElement)) {
            return;
        }

        input.addEventListener('change', () => handleSelection(input));

        wireDropzone(input);

        if (existingKeyFor(input) !== '') {
            setStatus(input, 'This file is already uploaded. Save to attach it.', 'success');
        } else {
            render(input);
        }

        syncSubmitState(input);
    });
};
