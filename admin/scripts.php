<script>
    (function () {
        document.querySelectorAll('[data-open-dialog]').forEach(function (button) {
            button.addEventListener('click', function () {
                var dialog = document.getElementById(button.getAttribute('data-open-dialog'));
                if (dialog && dialog.classList.contains('student-dialog') && typeof dialog.showModal === 'function') {
                    dialog.showModal();
                }
            });
        });
        document.querySelectorAll('[data-close-student-dialog]').forEach(function (button) {
            button.addEventListener('click', function () {
                var dialog = button.closest('dialog');
                if (dialog) dialog.close();
            });
        });

        var gradeFilter = document.getElementById('student-grade-filter');
        var classFilter = document.getElementById('student-class-filter');
        function filterClasses(select, grade) {
            if (!select) return;
            Array.prototype.forEach.call(select.options, function (option) {
                var matches = !option.value || !grade || grade === 'all' || option.getAttribute('data-grade') === grade;
                option.hidden = !matches;
                option.disabled = !matches;
            });
            if (select.selectedOptions.length && select.selectedOptions[0].disabled) {
                select.value = select.options.length ? select.options[0].value : '';
            }
        }
        if (gradeFilter && classFilter) {
            gradeFilter.addEventListener('change', function () {
                filterClasses(classFilter, gradeFilter.value);
            });
            filterClasses(classFilter, gradeFilter.value);
        }
        var applyStudentFilter = document.getElementById('apply-student-filter');
        if (applyStudentFilter) {
            applyStudentFilter.addEventListener('click', function () {
                var query = new URLSearchParams();
                query.set('tab', 'students');
                query.set('grade_level', gradeFilter ? gradeFilter.value : 'all');
                if (classFilter && classFilter.value !== 'all') query.set('class_id', classFilter.value);
                window.location.href = 'index.php?' + query.toString();
            });
        }

        var movementFilters = document.querySelector('.student-movement-filters');
        if (movementFilters) {
            var sourceGrade = movementFilters.querySelector('[name="source_grade_level"]');
            var sourceClass = movementFilters.querySelector('[name="class_id"]');
            var targetGrade = movementFilters.querySelector('[name="target_grade_level"]');
            var targetClass = movementFilters.querySelector('[name="target_class_id"]');
            if (sourceGrade && sourceClass) {
                sourceGrade.addEventListener('change', function () {
                    filterClasses(sourceClass, sourceGrade.value);
                });
                filterClasses(sourceClass, sourceGrade.value);
            }
            if (targetGrade && targetClass) {
                targetGrade.addEventListener('change', function () {
                    filterClasses(targetClass, targetGrade.value);
                });
                filterClasses(targetClass, targetGrade.value);
            }
        }

        var graduationForm = document.querySelector('[data-graduation-form]');
        if (graduationForm) {
            var graduateBoxes = Array.prototype.slice.call(graduationForm.querySelectorAll('input[name="student_ids[]"]'));
            var graduateAll = graduationForm.querySelector('[data-graduate-all]');
            var graduationPeriod = graduationForm.querySelector('[data-graduation-period]');
            var selectedCount = function () {
                return graduateBoxes.filter(function (box) { return box.checked; }).length;
            };
            var selectedYear = function () {
                var option = graduationPeriod.selectedOptions[0];
                return option ? option.getAttribute('data-year') : '';
            };
            var refreshGraduation = function () {
                var year = selectedYear();
                graduationForm.querySelector('[data-graduation-year]').textContent = year || '-';
                graduateBoxes.forEach(function (box) {
                    var label = box.closest('tr').querySelector('[data-graduation-label]');
                    label.textContent = box.checked ? 'Lulus \u2192 Alumni ' + year : 'Belum diproses';
                    label.className = 'badge ' + (box.checked ? 'green' : 'gray');
                });
                graduateAll.checked = graduateBoxes.length > 0 && selectedCount() === graduateBoxes.length;
            };
            graduateAll.addEventListener('change', function () {
                graduateBoxes.forEach(function (box) { box.checked = graduateAll.checked; });
                refreshGraduation();
            });
            graduateBoxes.forEach(function (box) { box.addEventListener('change', refreshGraduation); });
            graduationPeriod.addEventListener('change', refreshGraduation);
            graduationForm.addEventListener('submit', function (event) {
                if (selectedCount() === 0) {
                    event.preventDefault();
                    window.alert('Pilih minimal satu siswa yang lulus.');
                } else if (!window.confirm('Luluskan ' + selectedCount() + ' siswa dan masukkan ke alumni tahun ajaran ' + selectedYear() + '?')) {
                    event.preventDefault();
                }
            });
            refreshGraduation();
        }

        function csvCell(value) {
            return '"' + String(value).replace(/"/g, '""') + '"';
        }
        function tableValues(table, rows) {
            var headers = Array.prototype.slice.call(table.querySelectorAll('thead th'));
            if (headers.length && headers[headers.length - 1].textContent.trim().toLowerCase() === 'aksi') headers.pop();
            var values = [headers.map(function (header) { return header.textContent.trim(); })];
            rows.forEach(function (row, index) {
                values.push(headers.map(function (header, column) {
                    var cell = row.cells[column];
                    if (!cell) return '';
                    if (cell.hasAttribute('data-export-value')) return cell.getAttribute('data-export-value');
                    var numberCell = cell.querySelector('[data-row-number]');
                    if (numberCell) return String(index + 1);
                    return cell.innerText.trim().replace(/\s+/g, ' ');
                }));
            });
            return values;
        }
        document.querySelectorAll('table[id]').forEach(function (table) {
            var tableId = table.id;
            if (!document.querySelector('[data-table-tools="' + tableId + '"]')) return;
            var body = table.tBodies[0];
            if (!body) return;
            var rows = Array.prototype.slice.call(body.querySelectorAll('tr[data-table-row]'));
            var emptyRow = body.querySelector('tr[data-table-empty]');
            var fixedEmptyRow = Array.prototype.slice.call(body.rows).filter(function (row) {
                return !row.hasAttribute('data-table-row') && !row.hasAttribute('data-table-empty');
            })[0] || null;
            var search = document.querySelector('[data-table-search="' + tableId + '"]');
            var pageSize = document.querySelector('[data-table-size="' + tableId + '"]');
            var status = document.querySelector('[data-table-status="' + tableId + '"]');
            var pagination = document.querySelector('[data-table-pages="' + tableId + '"]');
            var filteredRows = rows.slice();
            var page = 1;
            var sortColumn = -1;
            var sortDirection = 1;

            function render() {
                var term = search ? search.value.trim().toLocaleLowerCase() : '';
                filteredRows = rows.filter(function (row) {
                    return row.innerText.toLocaleLowerCase().indexOf(term) !== -1;
                });
                if (sortColumn >= 0) {
                    filteredRows.sort(function (left, right) {
                        var leftText = left.cells[sortColumn] ? left.cells[sortColumn].innerText.trim() : '';
                        var rightText = right.cells[sortColumn] ? right.cells[sortColumn].innerText.trim() : '';
                        var leftNumber = Number(leftText.replace(/[^\d,.-]/g, '').replace(',', '.'));
                        var rightNumber = Number(rightText.replace(/[^\d,.-]/g, '').replace(',', '.'));
                        var comparison = leftText !== '' && rightText !== '' && !isNaN(leftNumber) && !isNaN(rightNumber)
                            ? leftNumber - rightNumber
                            : leftText.localeCompare(rightText, 'id', {numeric: true, sensitivity: 'base'});
                        return comparison * sortDirection;
                    });
                }
                var size = pageSize ? parseInt(pageSize.value, 10) : 10;
                if (!size || size < 1) size = 10;
                var pages = Math.max(1, Math.ceil(filteredRows.length / size));
                page = Math.min(page, pages);
                var start = (page - 1) * size;
                var end = Math.min(start + size, filteredRows.length);
                rows.forEach(function (row) { row.hidden = true; });
                filteredRows.forEach(function (row, index) {
                    row.hidden = index < start || index >= end;
                    var numberCell = row.querySelector('[data-row-number]');
                    if (numberCell) numberCell.textContent = String(index + 1);
                    body.appendChild(row);
                });
                if (emptyRow) emptyRow.hidden = filteredRows.length > 0 || (rows.length === 0 && fixedEmptyRow !== null);
                if (fixedEmptyRow) fixedEmptyRow.hidden = rows.length > 0;
                if (status) {
                    status.textContent = filteredRows.length
                        ? 'Showing ' + (start + 1) + ' to ' + end + ' of ' + filteredRows.length + ' entries'
                        : 'Showing 0 to 0 of 0 entries';
                }
                if (pagination) {
                    pagination.textContent = '';
                    [
                        ['First', 1],
                        ['Previous', Math.max(1, page - 1)],
                        [String(page), page],
                        ['Next', Math.min(pages, page + 1)],
                        ['Last', pages]
                    ].forEach(function (item, index) {
                        var element = index === 2 ? document.createElement('span') : document.createElement('button');
                        element.textContent = item[0];
                        if (index !== 2) {
                            element.type = 'button';
                            element.disabled = (index < 2 && page === 1) || (index > 2 && page === pages);
                            element.addEventListener('click', function () {
                                page = item[1];
                                render();
                            });
                        }
                        pagination.appendChild(element);
                    });
                }
            }
            if (search) search.addEventListener('input', function () { page = 1; render(); });
            if (pageSize) pageSize.addEventListener('change', function () { page = 1; render(); });
            table.querySelectorAll('th[data-sort-column]').forEach(function (header) {
                function sort() {
                    var nextColumn = parseInt(header.getAttribute('data-sort-column'), 10);
                    if (sortColumn === nextColumn) sortDirection *= -1;
                    else { sortColumn = nextColumn; sortDirection = 1; }
                    table.querySelectorAll('th[data-sort-column]').forEach(function (other) {
                        other.setAttribute('aria-sort', other === header
                            ? (sortDirection === 1 ? 'ascending' : 'descending')
                            : 'none');
                    });
                    page = 1;
                    render();
                }
                header.addEventListener('click', sort);
                header.addEventListener('keydown', function (event) {
                    if (event.key === 'Enter' || event.key === ' ') {
                        event.preventDefault();
                        sort();
                    }
                });
            });
            document.querySelectorAll('[data-table-copy="' + tableId + '"]').forEach(function (button) {
                button.addEventListener('click', function () {
                    var text = tableValues(table, filteredRows).map(function (row) { return row.join('\t'); }).join('\n');
                    if (navigator.clipboard && navigator.clipboard.writeText) {
                        navigator.clipboard.writeText(text).catch(function () { window.alert('Data tidak dapat disalin.'); });
                        return;
                    }
                    var temporary = document.createElement('textarea');
                    temporary.value = text;
                    temporary.style.position = 'fixed';
                    temporary.style.opacity = '0';
                    document.body.appendChild(temporary);
                    temporary.select();
                    var copied = document.execCommand('copy');
                    temporary.remove();
                    if (!copied) window.alert('Data tidak dapat disalin di browser ini.');
                });
            });
            document.querySelectorAll('[data-table-print="' + tableId + '"]').forEach(function (button) {
                button.addEventListener('click', function () { window.print(); });
            });
            document.querySelectorAll('[data-table-export="' + tableId + '"]').forEach(function (button) {
                button.addEventListener('click', function () {
                    var csv = tableValues(table, filteredRows).map(function (row) {
                        return row.map(csvCell).join(',');
                    }).join('\r\n');
                    var file = new Blob(['\uFEFF' + csv], {type: 'text/csv;charset=utf-8'});
                    var url = URL.createObjectURL(file);
                    var link = document.createElement('a');
                    link.href = url;
                    link.download = tableId + '.csv';
                    document.body.appendChild(link);
                    link.click();
                    link.remove();
                    window.setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
                });
            });
            render();
        });
    }());
</script>
