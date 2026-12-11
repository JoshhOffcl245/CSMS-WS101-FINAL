(function () {
    var ICONS = {
        x: '<path d="M18 6 6 18M6 6l12 12"/>',
        alert: '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4M12 17h.01"/>',
        left: '<path d="m15 18-6-6 6-6"/>',
        right: '<path d="m9 18 6-6-6-6"/>'
    };

    function svg(name) {
        return '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + ICONS[name] + '</svg>';
    }

    var body = document.body;
    var sidebar = document.getElementById('sidebar');
    var toggle = document.querySelector('[data-sidebar-toggle]');

    function setSidebar(open) {
        body.classList.toggle('sidebar-open', open);
        if (toggle) {
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
        if (open && sidebar) {
            var first = sidebar.querySelector('.nav-link.active, .nav-link');
            if (first) first.focus();
        } else if (!open && toggle && sidebar && sidebar.contains(document.activeElement)) {
            toggle.focus();
        }
    }

    if (toggle) {
        toggle.addEventListener('click', function () { setSidebar(!body.classList.contains('sidebar-open')); });
    }
    document.querySelectorAll('[data-sidebar-close]').forEach(function (el) {
        el.addEventListener('click', function () { setSidebar(false); });
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && body.classList.contains('sidebar-open')) {
            setSidebar(false);
        }
    });

    function dismissToast(toast) {
        if (toast.classList.contains('is-hiding')) return;
        toast.classList.add('is-hiding');
        setTimeout(function () { toast.remove(); }, 200);
    }

    function setupToast(toast) {
        var close = document.createElement('button');
        close.type = 'button';
        close.className = 'btn-icon';
        close.setAttribute('aria-label', 'Dismiss notification');
        close.innerHTML = svg('x');
        close.addEventListener('click', function () { dismissToast(toast); });
        toast.appendChild(close);

        if (toast.classList.contains('toast-error')) return;
        var timer = setTimeout(function () { dismissToast(toast); }, 5000);
        toast.addEventListener('mouseenter', function () { clearTimeout(timer); });
        toast.addEventListener('mouseleave', function () { timer = setTimeout(function () { dismissToast(toast); }, 2500); });
    }

    document.querySelectorAll('[data-toast]').forEach(setupToast);

    var dialog = null;
    function confirmDialog(message, actionLabel, tone) {
        if (typeof HTMLDialogElement !== 'function') {
            return Promise.resolve(window.confirm(message));
        }
        if (!dialog) {
            dialog = document.createElement('dialog');
            dialog.className = 'modal';
            dialog.setAttribute('aria-labelledby', 'confirm-title');
            dialog.setAttribute('aria-describedby', 'confirm-text');
            dialog.innerHTML =
                '<form method="dialog">' +
                '<div class="modal-body"><span class="modal-icon">' + svg('alert') + '</span>' +
                '<div><h2 id="confirm-title">Are you sure?</h2><p id="confirm-text"></p></div></div>' +
                '<div class="modal-actions">' +
                '<button class="btn" value="cancel" type="submit">Cancel</button>' +
                '<button class="btn btn-danger" value="ok" type="submit" data-confirm-ok></button>' +
                '</div></form>';
            body.appendChild(dialog);
        }
        dialog.querySelector('#confirm-text').textContent = message;
        var ok = dialog.querySelector('[data-confirm-ok]');
        var neutral = tone === 'neutral';
        ok.textContent = actionLabel || 'Confirm';
        ok.className = 'btn ' + (neutral ? 'btn-primary' : 'btn-danger');
        dialog.querySelector('.modal-icon').classList.toggle('is-neutral', neutral);
        dialog.querySelector('#confirm-title').textContent = neutral ? 'Please confirm' : 'Are you sure?';
        dialog.returnValue = 'cancel';

        return new Promise(function (resolve) {
            dialog.addEventListener('close', function onClose() {
                dialog.removeEventListener('close', onClose);
                resolve(dialog.returnValue === 'ok');
            });
            dialog.showModal();
            dialog.querySelector('button[value="cancel"]').focus();
        });
    }

    function markLoading(form, submitter) {
        var button = submitter || form.querySelector('button[type="submit"], button:not([type])');
        if (!button || form.method.toLowerCase() === 'get') return;
        button.classList.add('is-loading');
        button.setAttribute('aria-busy', 'true');
        setTimeout(function () { button.disabled = true; }, 0);
    }

    document.addEventListener('submit', function (event) {
        var form = event.target;
        var message = form.getAttribute('data-confirm');

        if (message && form.dataset.confirmed !== '1') {
            event.preventDefault();
            var submitter = event.submitter || null;
            confirmDialog(message, form.getAttribute('data-confirm-action'), form.getAttribute('data-confirm-tone')).then(function (yes) {
                if (!yes) return;
                form.dataset.confirmed = '1';
                if (form.requestSubmit) {
                    form.requestSubmit(submitter && submitter.form === form ? submitter : undefined);
                } else {
                    markLoading(form, submitter);
                    form.submit();
                }
            });
            return;
        }
        delete form.dataset.confirmed;

        if (event.defaultPrevented || form.hasAttribute('data-proof-form')) return;
        markLoading(form, event.submitter);
        body.classList.add('is-navigating');
    });

    document.addEventListener('click', function (event) {
        var link = event.target.closest ? event.target.closest('a[href]') : null;
        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        if (link.target && link.target !== '_self') return;
        if (link.hasAttribute('download') || link.origin !== location.origin) return;
        if (link.pathname === location.pathname && link.search === location.search && link.hash) return;
        body.classList.add('is-navigating');
    });

    window.addEventListener('pageshow', function () {
        body.classList.remove('is-navigating');
        document.querySelectorAll('.is-loading').forEach(function (el) {
            el.classList.remove('is-loading');
            el.removeAttribute('aria-busy');
            el.disabled = false;
        });
    });

    document.querySelectorAll('input[type="password"]').forEach(function (input) {
        var wrap = document.createElement('span');
        wrap.className = 'pw-wrap';
        input.parentNode.insertBefore(wrap, input);
        wrap.appendChild(input);

        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'pw-toggle';
        btn.textContent = 'Show';
        btn.setAttribute('aria-label', 'Show password');
        btn.addEventListener('click', function (event) {
            event.preventDefault();
            var hidden = input.type === 'password';
            input.type = hidden ? 'text' : 'password';
            btn.textContent = hidden ? 'Hide' : 'Show';
            btn.setAttribute('aria-label', hidden ? 'Hide password' : 'Show password');
            input.focus();
        });
        wrap.appendChild(btn);
    });

    var firstInvalid = document.querySelector('.is-invalid input, .is-invalid select, .is-invalid textarea');
    if (firstInvalid) {
        firstInvalid.focus({ preventScroll: true });
        firstInvalid.scrollIntoView({ block: 'center' });
    }
    document.querySelectorAll('.is-invalid').forEach(function (field) {
        var control = field.querySelector('input, select, textarea');
        if (!control) return;
        var clear = function () {
            field.classList.remove('is-invalid');
            control.removeAttribute('aria-invalid');
            var error = field.querySelector('.field-error');
            if (error) error.remove();
        };
        control.addEventListener('input', clear, { once: true });
        control.addEventListener('change', clear, { once: true });
    });

    function fieldMessage(input, liveOnly) {
        if (input.validity && input.validity.badInput) return 'Enter a complete, valid date (month, day and year).';
        var value = input.value.trim();
        if (value === '') {
            if (liveOnly || !input.required) return '';
            var label = input.closest('.field').querySelector('span').textContent;
            return label.replace(/\s*\(optional\)\s*$/i, '') + ' is required.';
        }
        var rules = JSON.parse(input.getAttribute('data-rules') || '[]');
        for (var i = 0; i < rules.length; i++) {
            if (liveOnly && !rules[i][2]) continue;
            if (!new RegExp(rules[i][0], 'u').test(value)) return rules[i][1];
        }
        if (input.type === 'date') {
            if (!/^[1-9]\d{3}-\d{2}-\d{2}$/.test(value)) return 'Enter a valid date with a 4-digit year.';
            if (input.max && value > input.max) return input.getAttribute('data-max-msg') || 'Date is too late.';
            var after = input.form.elements[input.getAttribute('data-after') || ''];
            if (after && after.value && value < after.value) return input.getAttribute('data-after-msg') || 'Date is too early.';
        }
        return '';
    }

    function showFieldError(input, message) {
        var field = input.closest('.field');
        var error = field.querySelector('.field-error');
        field.classList.toggle('is-invalid', message !== '');
        if (message === '') {
            if (error) error.remove();
            input.removeAttribute('aria-invalid');
            input.removeAttribute('aria-describedby');
            return;
        }
        if (!error) {
            error = document.createElement('small');
            error.className = 'field-error';
            error.id = 'err-' + input.name;
            field.appendChild(error);
        }
        error.textContent = message;
        input.setAttribute('aria-invalid', 'true');
        input.setAttribute('aria-describedby', error.id);
    }

    document.querySelectorAll('form[data-validate]').forEach(function (form) {
        var inputs = Array.prototype.slice.call(form.querySelectorAll('[data-rules], [required], input[type="date"]'));
        inputs.forEach(function (input) {
            input.addEventListener('input', function () {
                var wasInvalid = input.closest('.field').classList.contains('is-invalid');
                showFieldError(input, fieldMessage(input, !wasInvalid));
            });
            input.addEventListener('change', function () {
                showFieldError(input, fieldMessage(input, false));
                form.querySelectorAll('[data-after="' + input.name + '"]').forEach(function (later) {
                    later.min = input.value;
                    if (later.value || later.validity.badInput) showFieldError(later, fieldMessage(later, false));
                });
            });
        });
        form.addEventListener('submit', function (event) {
            var first = null;
            inputs.forEach(function (input) {
                var message = fieldMessage(input, false);
                showFieldError(input, message);
                if (message && !first) first = input;
            });
            if (first) {
                event.preventDefault();
                first.focus();
            }
        });
    });

    document.querySelectorAll('form[data-auto-submit]').forEach(function (form) {
        form.addEventListener('change', function (event) {
            if (!event.target.matches('select, input[type="checkbox"]')) return;
            if (form.requestSubmit) form.requestSubmit(); else form.submit();
        });
    });

    document.addEventListener('keydown', function (event) {
        var tag = document.activeElement ? document.activeElement.tagName : '';
        if (event.key !== '/' || ['INPUT', 'TEXTAREA', 'SELECT'].indexOf(tag) !== -1 || event.metaKey || event.ctrlKey) return;
        var box = document.querySelector('.toolbar input[type="search"]') || document.getElementById('global-search');
        if (!box) return;
        event.preventDefault();
        box.focus();
        box.select();
    });

    function cellValue(row, index) {
        var cell = row.cells[index];
        if (!cell) return '';
        if (cell.hasAttribute('data-sort')) return cell.getAttribute('data-sort');
        return cell.textContent.replace(/\s+/g, ' ').trim();
    }

    function compare(a, b) {
        var na = parseFloat(a.replace(/[₱,\s]/g, ''));
        var nb = parseFloat(b.replace(/[₱,\s]/g, ''));
        if (!isNaN(na) && !isNaN(nb) && /^[₱\d.,\s-]+$/.test(a) && /^[₱\d.,\s-]+$/.test(b)) return na - nb;
        return a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' });
    }

    function enhanceTable(table) {
        var tbody = table.tBodies[0];
        if (!tbody) return;
        var headers = Array.prototype.slice.call(table.tHead ? table.tHead.rows[0].cells : []);
        var rows = Array.prototype.slice.call(tbody.rows);
        var pageSize = parseInt(table.getAttribute('data-page-size'), 10) || 10;
        var page = 1;

        rows.forEach(function (row) {
            Array.prototype.forEach.call(row.cells, function (cell, i) {
                if (headers[i]) cell.setAttribute('data-label', headers[i].textContent.trim());
            });
        });
        table.classList.add('is-stacked');

        var pager = null;
        var wrap = table.closest('.table-wrap') || table.parentNode;

        function render() {
            var pages = Math.max(1, Math.ceil(rows.length / pageSize));
            page = Math.min(page, pages);
            rows.forEach(function (row, i) {
                row.hidden = rows.length > pageSize && (i < (page - 1) * pageSize || i >= page * pageSize);
                tbody.appendChild(row);
            });
            if (!pager) return;
            var start = (page - 1) * pageSize + 1;
            var end = Math.min(page * pageSize, rows.length);
            pager.querySelector('[data-pager-info]').textContent = 'Showing ' + start + '–' + end + ' of ' + rows.length;
            var buttons = pager.querySelector('.pager-buttons');
            buttons.innerHTML = '';
            buttons.appendChild(pageButton(svg('left'), page - 1, page === 1, 'Previous page'));
            for (var p = 1; p <= pages; p++) {
                if (pages > 7 && p !== 1 && p !== pages && Math.abs(p - page) > 1) {
                    if (p === 2 || p === pages - 1) {
                        var gap = document.createElement('span');
                        gap.textContent = '…';
                        gap.setAttribute('aria-hidden', 'true');
                        buttons.appendChild(gap);
                    }
                    continue;
                }
                var b = pageButton(String(p), p, false, 'Page ' + p);
                if (p === page) b.setAttribute('aria-current', 'page');
                buttons.appendChild(b);
            }
            buttons.appendChild(pageButton(svg('right'), page + 1, page === pages, 'Next page'));
        }

        function pageButton(html, target, disabled, label) {
            var b = document.createElement('button');
            b.type = 'button';
            b.innerHTML = html;
            b.disabled = disabled;
            b.setAttribute('aria-label', label);
            b.addEventListener('click', function () {
                page = target;
                render();
                table.scrollIntoView({ block: 'nearest' });
            });
            return b;
        }

        if (rows.length > pageSize) {
            pager = document.createElement('nav');
            pager.className = 'pager';
            pager.setAttribute('aria-label', 'Table pages');
            pager.innerHTML = '<span data-pager-info aria-live="polite"></span><div class="pager-buttons"></div>';
            wrap.parentNode.insertBefore(pager, wrap.nextSibling);
            if (wrap.classList.contains('card')) {
                wrap.style.marginBottom = '0';
                wrap.style.borderBottomLeftRadius = '0';
                wrap.style.borderBottomRightRadius = '0';
                pager.classList.add('card');
                pager.style.borderTopLeftRadius = '0';
                pager.style.borderTopRightRadius = '0';
                pager.style.borderTop = '0';
                pager.style.padding = '.7rem 1rem';
            }
        }

        headers.forEach(function (th, index) {
            if (!th.textContent.trim() || th.hasAttribute('data-nosort')) return;
            var label = th.textContent.trim();
            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'th-sort';
            button.textContent = label;
            th.textContent = '';
            th.appendChild(button);
            button.addEventListener('click', function () {
                var dir = th.getAttribute('aria-sort') === 'ascending' ? 'descending' : 'ascending';
                headers.forEach(function (h) { h.removeAttribute('aria-sort'); });
                th.setAttribute('aria-sort', dir);
                rows.sort(function (a, b) {
                    var r = compare(cellValue(a, index), cellValue(b, index));
                    return dir === 'ascending' ? r : -r;
                });
                page = 1;
                render();
            });
        });

        render();
    }

    document.querySelectorAll('table[data-table]').forEach(enhanceTable);

    document.querySelectorAll('[data-print]').forEach(function (button) {
        button.addEventListener('click', function () { window.print(); });
    });

    var menus = document.querySelectorAll('[data-menu]');
    document.addEventListener('click', function (event) {
        menus.forEach(function (menu) {
            if (menu.open && !menu.contains(event.target)) menu.open = false;
        });
    });
    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') return;
        menus.forEach(function (menu) {
            if (!menu.open) return;
            menu.open = false;
            menu.querySelector('summary').focus();
        });
    });

    document.querySelectorAll('form[data-prices]').forEach(function (form) {
        var prices = JSON.parse(form.getAttribute('data-prices') || '{}');
        var service = form.querySelector('select[name="service_id"]');
        var cost = form.querySelector('input[name="total_cost"]');
        if (!service || !cost) return;
        var money = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });
        var hint = document.createElement('small');
        hint.className = 'field-hint';
        hint.setAttribute('aria-live', 'polite');
        cost.insertAdjacentElement('afterend', hint);
        function update() {
            var price = prices[service.value];
            var has = price !== undefined;
            cost.placeholder = has ? money.format(price) : 'Uses service price';
            hint.textContent = has ? (cost.value === '' ? 'Blank uses the service price of ' + money.format(price) + '.' : 'Service base price is ' + money.format(price) + '.') : 'Choose a service to see its base price.';
        }
        service.addEventListener('change', update);
        cost.addEventListener('input', update);
        update();
    });

    document.querySelectorAll('[data-proof-form]').forEach(function (form) {
        var input = form.querySelector('input[type="file"]');
        var zone = form.querySelector('.drop-zone');
        var list = form.querySelector('[data-file-list]');
        var button = form.querySelector('button[type="submit"]');
        var maxFiles = parseInt(input.getAttribute('data-max-files'), 10) || 5;

        function rebuildList(files) {
            list.innerHTML = '';
            Array.prototype.forEach.call(files, function (file, idx) {
                var pill = document.createElement('span');
                pill.className = 'file-pill';
                pill.textContent = file.name + ' (' + (file.size / 1048576).toFixed(1) + ' MB)';
                var rm = document.createElement('button');
                rm.type = 'button';
                rm.className = 'file-pill-rm';
                rm.setAttribute('aria-label', 'Remove ' + file.name);
                rm.textContent = '✕';
                rm.addEventListener('click', function (e) {
                    e.stopPropagation();
                    var dt = new DataTransfer();
                    Array.prototype.forEach.call(input.files, function (f, i) {
                        if (i !== idx) dt.items.add(f);
                    });
                    input.files = dt.files;
                    rebuildList(input.files);
                });
                pill.appendChild(rm);
                list.appendChild(pill);
            });
            input.setCustomValidity(files.length > maxFiles ? 'Choose up to ' + maxFiles + ' files at a time.' : '');
        }

        input.addEventListener('change', function () { rebuildList(input.files); });
        ['dragenter', 'dragover'].forEach(function (type) {
            zone.addEventListener(type, function () { zone.classList.add('is-dragging'); });
        });
        ['dragleave', 'drop'].forEach(function (type) {
            zone.addEventListener(type, function () { zone.classList.remove('is-dragging'); });
        });

        form.addEventListener('submit', function (event) {
            if (event.defaultPrevented) return;
            if (!input.checkValidity()) {
                event.preventDefault();
                input.reportValidity();
                return;
            }
            button.disabled = true;
            button.classList.add('is-loading');
            body.classList.add('is-navigating');
        });
    });
})();
