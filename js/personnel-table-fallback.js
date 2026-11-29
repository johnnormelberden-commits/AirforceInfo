(function () {
    "use strict";

    document.addEventListener("DOMContentLoaded", function () {
        const table = document.getElementById("personnelTable");
        const controls = document.getElementById("personnelFallbackControls");
        const footer = document.getElementById("personnelFallbackFooter");
        const info = document.getElementById("personnelFallbackInfo");
        const pagination = document.getElementById("personnelFallbackPagination");

        if (!table || !controls || !footer) return;

        const dataTablesApi =
            window.jQuery &&
            window.jQuery.fn &&
            window.jQuery.fn.DataTable &&
            window.jQuery.fn.DataTable.isDataTable(table)
                ? window.jQuery(table).DataTable()
                : null;

        if (dataTablesApi) {
            const pluginControls = document.querySelector("#personnelTable_wrapper .dataTables_length") &&
                document.querySelector("#personnelTable_wrapper .dataTables_filter");
            const loadedCount = Number(table.dataset.recordCount || 0);
            const filteredCount = dataTablesApi.rows({ search: "applied" }).count();
            const pageLength = dataTablesApi.page.len();
            const expectedVisible = pageLength === -1
                ? filteredCount
                : Math.min(filteredCount, pageLength);
            const visibleRows = Array.from(table.tBodies[0].rows).filter((row) =>
                row.cells.length === 11 && !row.hidden && getComputedStyle(row).display !== "none"
            );
            const visibleActionRows = visibleRows.filter((row) =>
                row.querySelector(".action-btn.edit") && row.querySelector(".action-btn.delete")
            ).length;
            const filteredAsExpected = Boolean(table.dataset.search.trim()) || filteredCount === loadedCount;
            const tableIsHealthy = pluginControls &&
                dataTablesApi.rows().count() === loadedCount &&
                filteredAsExpected &&
                visibleRows.length >= expectedVisible &&
                visibleActionRows === visibleRows.length;

            if (tableIsHealthy) return;

            try {
                dataTablesApi.destroy();
            } catch (error) {
                console.warn("Could not reset the personnel table plugin; using the built-in table controls.", error);
            }
        }

        controls.hidden = false;
        footer.hidden = false;

        const pageSize = document.getElementById("personnelPageSize");
        const search = document.getElementById("personnelFallbackSearch");
        const body = table.tBodies[0];
        const rows = Array.from(body.rows).filter((row) => row.cells.length === 11);
        Array.from(body.rows).filter((row) => row.cells.length !== 11).forEach((row) => {
            row.hidden = true;
        });
        rows.forEach((row) => {
            row.hidden = false;
            row.style.display = "";
        });
        let currentPage = 1;
        let filteredRows = rows.slice();

        function makePageButton(label, page, disabled, active) {
            const button = document.createElement("button");
            button.type = "button";
            button.textContent = label;
            button.className = "fallback-page-button" + (active ? " active" : "");
            button.disabled = disabled;
            button.setAttribute("aria-label", label === "Previous" || label === "Next" ? label : "Page " + label);
            button.addEventListener("click", function () {
                currentPage = page;
                render();
            });
            return button;
        }

        function render() {
            const query = search.value.trim().toLocaleLowerCase();
            const matchingRows = rows.filter((row) => {
                const searchableText = Array.from(row.cells)
                    .slice(0, -1)
                    .map((cell) => cell.textContent || "")
                    .join(" ")
                    .toLocaleLowerCase();
                return searchableText.includes(query);
            });
            filteredRows = matchingRows;

            const selectedSize = pageSize.value === "all" ? matchingRows.length : Number(pageSize.value);
            const rowsPerPage = selectedSize > 0 ? selectedSize : 1;
            const totalPages = Math.max(1, Math.ceil(matchingRows.length / rowsPerPage));
            currentPage = Math.min(currentPage, totalPages);
            const firstIndex = matchingRows.length ? (currentPage - 1) * rowsPerPage : 0;
            const lastIndex = pageSize.value === "all"
                ? matchingRows.length
                : Math.min(firstIndex + rowsPerPage, matchingRows.length);

            rows.forEach((row) => { row.hidden = true; });
            matchingRows.slice(firstIndex, lastIndex).forEach((row) => { row.hidden = false; });

            let emptyRow = body.querySelector(".fallback-empty-row");
            if (matchingRows.length === 0) {
                if (!emptyRow) {
                    emptyRow = document.createElement("tr");
                    emptyRow.className = "fallback-empty-row";
                    emptyRow.innerHTML = '<td colspan="11">No matching personnel records found.</td>';
                    body.appendChild(emptyRow);
                }
                emptyRow.hidden = false;
            } else if (emptyRow) {
                emptyRow.hidden = true;
            }

            info.textContent = matchingRows.length
                ? "Showing " + (firstIndex + 1) + " to " + lastIndex + " of " + matchingRows.length + " personnel records (" + rows.length + " total)"
                : "Showing 0 to 0 of 0 personnel records (" + rows.length + " total)";

            pagination.replaceChildren();
            if (totalPages > 1) {
                pagination.appendChild(makePageButton("Previous", Math.max(1, currentPage - 1), currentPage === 1, false));
                const startPage = Math.max(1, currentPage - 2);
                const endPage = Math.min(totalPages, startPage + 4);
                for (let page = startPage; page <= endPage; page += 1) {
                    pagination.appendChild(makePageButton(String(page), page, false, page === currentPage));
                }
                pagination.appendChild(makePageButton("Next", Math.min(totalPages, currentPage + 1), currentPage === totalPages, false));
            }
        }

        pageSize.addEventListener("change", function () {
            currentPage = 1;
            render();
        });
        search.addEventListener("input", function () {
            currentPage = 1;
            render();
        });

        function closeExportMenu() {
            document.getElementById("copyFileMenu")?.classList.remove("show");
            document.getElementById("copyFileToggle")?.classList.remove("open");
        }

        function downloadCsv() {
            const headers = Array.from(table.tHead.rows[0].cells)
                .slice(0, -1)
                .map((cell) => cell.textContent.trim());
            const csvRows = [headers, ...filteredRows.map((row) =>
                Array.from(row.cells).slice(0, -1).map((cell) => (cell.innerText || cell.textContent || "").trim())
            )];
            const csv = "\uFEFF" + csvRows.map((row) => row.map((value) =>
                '"' + String(value).replace(/"/g, '""') + '"'
            ).join(",")).join("\r\n");
            const url = URL.createObjectURL(new Blob([csv], { type: "text/csv;charset=utf-8" }));
            const link = document.createElement("a");
            link.href = url;
            link.download = "CMO_Training_Squadron_Personnel.csv";
            link.click();
            URL.revokeObjectURL(url);
        }

        function printRecords(event) {
            event.preventDefault();
            event.stopPropagation();
            closeExportMenu();

            const previousSize = pageSize.value;
            pageSize.value = "all";
            render();
            window.addEventListener("afterprint", function restorePageSize() {
                pageSize.value = previousSize;
                render();
            }, { once: true });
            window.print();
        }

        const exportExcel = document.getElementById("exportExcel");
        if (exportExcel) {
            exportExcel.addEventListener("click", function (event) {
                event.preventDefault();
                event.stopPropagation();
                closeExportMenu();
                downloadCsv();
            });
        }

        ["exportPDF", "exportPrint"].forEach((id) => {
            const link = document.getElementById(id);
            if (link) link.addEventListener("click", printRecords);
        });

        render();
    });
})();
