document.addEventListener('DOMContentLoaded', () => {
    if (typeof rwcmConfig === 'undefined') {
        return;
    }

    const request = async (data, nonce) => {
        data.set('nonce', nonce);
        const response = await fetch(rwcmConfig.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            body: data,
        });
        const payload = await response.json();
        if (!response.ok || !payload.success) {
            throw new Error(payload.data?.message || rwcmConfig.strings.error);
        }
        return payload.data;
    };

    const watchJob = async (id, onUpdate) => {
        for (let attempt = 0; attempt < 180; attempt += 1) {
            const data = new FormData();
            data.set('action', 'rwcm_job_status');
            data.set('id', id);
            const job = await request(data, rwcmConfig.operationNonce);
            onUpdate(job);
            if (job.status === 'succeeded' || job.status === 'failed') {
                return job;
            }
            await new Promise((resolve) => window.setTimeout(resolve, 2000));
        }
        throw new Error(rwcmConfig.strings.pending);
    };

    const enqueueJob = async (type, values = {}) => {
        const data = new FormData();
        data.set('action', 'rwcm_queue_job');
        data.set('type', type);
        Object.entries(values).forEach(([key, value]) => data.set(key, value));
        return request(data, rwcmConfig.operationNonce);
    };

    const migration = document.querySelector('.rwcm-migration');
    if (migration) {
        const button = migration.querySelector('.rwcm-migration-plan');
        const status = migration.querySelector('.rwcm-status');
        button?.addEventListener('click', async () => {
            button.disabled = true;
            status.textContent = rwcmConfig.strings.checking;
            try {
                const queued = await enqueueJob('migration_plan');
                status.textContent = `${rwcmConfig.strings.pending} ${rwcmConfig.strings.workerHint}`;
                const finished = await watchJob(queued.id, (job) => {
                    if (job.status === 'running') {
                        status.textContent = job.message;
                    }
                });
                if (finished.status === 'failed') {
                    throw new Error(finished.message || rwcmConfig.strings.failed);
                }
                status.textContent = `${rwcmConfig.strings.migrationResult} ${finished.message}`;
            } catch (error) {
                status.textContent = error.message || rwcmConfig.strings.failed;
            } finally {
                button.disabled = false;
            }
        });
        return;
    }

    const section = document.querySelector('.rwcm-catalog');
    const form = document.querySelector('.rwcm-search-form');
    const status = document.querySelector('.rwcm-status');
    const results = document.querySelector('.rwcm-results');
    if (!section || !form || !status || !results) {
        return;
    }

    const packageForm = (item, source) => {
        const form = document.createElement('form');
        form.className = 'rwcm-package-form';
        const name = document.createElement('input');
        name.type = 'text';
        name.required = true;
        name.maxLength = 200;
        name.autocomplete = 'off';
        name.value = item.packageName || '';
        name.placeholder = rwcmConfig.strings.packageName;
        name.setAttribute('aria-label', rwcmConfig.strings.packageName);
        if (item.packageName) {
            name.readOnly = true;
        }
        const constraint = document.createElement('input');
        constraint.type = 'text';
        constraint.required = true;
        constraint.maxLength = 100;
        constraint.value = '*';
        constraint.placeholder = rwcmConfig.strings.constraint;
        constraint.setAttribute('aria-label', rwcmConfig.strings.constraint);
        const check = document.createElement('button');
        check.type = 'submit';
        check.className = 'button';
        check.textContent = rwcmConfig.strings.check;
        let requestedOperation = 'install';
        form.append(name, constraint, check);
        if (item.isInstalled && item.packageName) {
            const updateCheck = document.createElement('button');
            updateCheck.type = 'button';
            updateCheck.className = 'button';
            updateCheck.textContent = rwcmConfig.strings.checkUpdate;
            updateCheck.addEventListener('click', () => {
                requestedOperation = 'update';
                form.requestSubmit(check);
            });
            form.append(updateCheck);
        }

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            form.querySelectorAll('button').forEach((button) => { button.disabled = true; });
            const rowStatus = document.createElement('p');
            rowStatus.setAttribute('role', 'status');
            rowStatus.textContent = rwcmConfig.strings.checking;
            form.after(rowStatus);
            try {
                const queued = await enqueueJob('package_plan', {
                    source,
                    package_name: name.value.trim(),
                    constraint: constraint.value.trim(),
                    repository_url: source === 'github' ? item.sourceUrl : '',
                    operation: requestedOperation,
                });
                rowStatus.textContent = `${rwcmConfig.strings.pending} ${rwcmConfig.strings.workerHint}`;
                const plan = await watchJob(queued.id, (job) => {
                    if (job.status === 'running') {
                        rowStatus.textContent = job.message;
                    }
                });
                if (plan.status === 'failed') {
                    throw new Error(plan.message || rwcmConfig.strings.failed);
                }
                rowStatus.textContent = rwcmConfig.strings.planPassed;
                const install = document.createElement('button');
                install.type = 'button';
                install.className = 'button button-primary';
                const currentOperation = requestedOperation;
                requestedOperation = 'install';
                install.textContent = currentOperation === 'update' ? rwcmConfig.strings.update : rwcmConfig.strings.install;
                rowStatus.after(install);
                install.addEventListener('click', async () => {
                    const update = currentOperation === 'update';
                    if (!window.confirm(update ? rwcmConfig.strings.confirmUpdate : rwcmConfig.strings.confirmInstall)) {
                        return;
                    }
                    install.disabled = true;
                    try {
                        const operation = await enqueueJob(update ? 'package_update' : 'package_install', { plan_id: plan.id });
                        rowStatus.textContent = `${rwcmConfig.strings.pending} ${rwcmConfig.strings.workerHint}`;
                        const finished = await watchJob(operation.id, (job) => {
                            if (job.status === 'running') {
                                rowStatus.textContent = job.message;
                            }
                        });
                        rowStatus.textContent = finished.message || (finished.status === 'failed' ? rwcmConfig.strings.failed : '');
                    } catch (error) {
                        rowStatus.textContent = error.message || rwcmConfig.strings.failed;
                        install.disabled = false;
                    }
                });
            } catch (error) {
                rowStatus.textContent = error.message || rwcmConfig.strings.failed;
                form.querySelectorAll('button').forEach((button) => { button.disabled = false; });
            }
        });
        return form;
    };

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        status.textContent = rwcmConfig.strings.searching;
        results.replaceChildren();

        const data = new FormData(form);
        data.set('action', 'rwcm_search');
        data.set('source', section.dataset.source || 'composer');

        try {
            const payload = await request(data, rwcmConfig.nonce);
            const items = payload.results || [];
            status.textContent = items.length ? '' : rwcmConfig.strings.empty;

            for (const item of items) {
                const row = document.createElement('li');
                const heading = document.createElement('strong');
                const description = document.createElement('p');
                const details = document.createElement('p');
                const link = document.createElement('a');
                heading.textContent = item.label;
                description.textContent = item.description || '';
                details.textContent = [item.packageName, item.version].filter(Boolean).join(' · ');
                link.textContent = 'Source details';
                try {
                    const sourceUrl = new URL(item.sourceUrl);
                    if (sourceUrl.protocol !== 'https:') {
                        throw new Error('Unsupported source URL');
                    }
                    link.href = sourceUrl.href;
                    link.target = '_blank';
                    link.rel = 'noopener noreferrer';
                } catch {
                    link.removeAttribute('href');
                }
                row.append(heading, description, details, link, packageForm(item, section.dataset.source || 'composer'));
                results.append(row);
            }
        } catch (error) {
            status.textContent = error.message || rwcmConfig.strings.error;
        }
    });
});
