/**
 * File: assets/script.js
 * Purpose: Sidebar menu button, confirm boxes, print button, department->doctor filter,
 *          add-medicine rows, and simple form validation.
 */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var i, j;

        // Mobile sidebar: Menu button opens it, the dark overlay or Escape closes it
        var toggle = document.getElementById('navToggle');
        var overlay = document.getElementById('sidebarOverlay');
        if (toggle) {
            toggle.addEventListener('click', function () { document.body.classList.toggle('sidebar-open'); });
        }
        if (overlay) {
            overlay.addEventListener('click', function () { document.body.classList.remove('sidebar-open'); });
        }
        document.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape') { document.body.classList.remove('sidebar-open'); }
        });

        // data-confirm="text" asks before continuing
        var confirmEls = document.querySelectorAll('[data-confirm]');
        for (i = 0; i < confirmEls.length; i++) {
            confirmEls[i].addEventListener('click', function (ev) {
                if (!window.confirm(this.getAttribute('data-confirm'))) { ev.preventDefault(); }
            });
        }

        // data-print opens the browser print window
        var printEls = document.querySelectorAll('[data-print]');
        for (i = 0; i < printEls.length; i++) {
            printEls[i].addEventListener('click', function () { window.print(); });
        }

        // Mobile number fields accept digits only
        var tels = document.querySelectorAll('input[type="tel"]');
        for (i = 0; i < tels.length; i++) {
            tels[i].addEventListener('input', function () { this.value = this.value.replace(/\D/g, ''); });
        }

        // Department select filters the doctor select (data-filters="doctorSelectId")
        var deptSelects = document.querySelectorAll('select[data-filters]');
        for (i = 0; i < deptSelects.length; i++) {
            (function (sel) {
                var target = document.getElementById(sel.getAttribute('data-filters'));
                if (!target) { return; }
                function apply() {
                    var opts = target.options;
                    for (j = 0; j < opts.length; j++) {
                        var d = opts[j].getAttribute('data-dept');
                        if (d === null) { continue; }
                        var show = (sel.value === '' || d === sel.value);
                        opts[j].hidden = !show;
                        opts[j].disabled = !show;
                        if (!show && opts[j].selected) { target.value = ''; }
                    }
                }
                sel.addEventListener('change', apply);
                apply();
            })(deptSelects[i]);
        }

        // "Add another medicine" button (data-add-row="tbodyId" data-max="10")
        var addBtns = document.querySelectorAll('[data-add-row]');
        for (i = 0; i < addBtns.length; i++) {
            addBtns[i].addEventListener('click', function () {
                var body = document.getElementById(this.getAttribute('data-add-row'));
                var max = parseInt(this.getAttribute('data-max'), 10) || 10;
                if (!body) { return; }
                var rows = body.getElementsByTagName('tr');
                if (rows.length >= max) { return; }
                var clone = rows[rows.length - 1].cloneNode(true);
                var inputs = clone.getElementsByTagName('input');
                for (var k = 0; k < inputs.length; k++) { inputs[k].value = ''; }
                body.appendChild(clone);
            });
        }

        // Simple checks before a form is sent (the server checks everything again)
        var forms = document.querySelectorAll('form');
        for (i = 0; i < forms.length; i++) {
            forms[i].addEventListener('submit', function (ev) {
                var pw = this.querySelector('input[name="password"], input[name="new_password"]');
                var cf = this.querySelector('input[name="confirm_password"]');
                if (pw && cf && pw.value !== cf.value) {
                    window.alert('Password and confirm password do not match.');
                    ev.preventDefault();
                    return;
                }
                var q1 = this.querySelector('select[name="question1"]');
                var q2 = this.querySelector('select[name="question2"]');
                if (q1 && q2 && q1.value !== '' && q1.value === q2.value) {
                    window.alert('Please choose two different security questions.');
                    ev.preventDefault();
                }
            });
        }
    });
})();
