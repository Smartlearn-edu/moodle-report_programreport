// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Interactive form and live curriculum search bindings for report_programreport.
 *
 * @module     report_programreport/matrix
 * @copyright  2026 Mohammad Nabil <mohammad@smartlearn.education>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';

/**
 * Render search suggestion items safely using DOM text nodes.
 *
 * @param {HTMLElement} container
 * @param {Array<Object>} items
 * @param {string} baseUrl
 */
const renderSearchResults = (container, items, baseUrl) => {
    container.innerHTML = '';
    if (!items.length) {
        const empty = document.createElement('div');
        empty.className = 'pr-search-empty small px-3 py-2';
        empty.textContent = container.dataset.emptyLabel || '';
        container.appendChild(empty);
        container.classList.remove('d-none');
        return;
    }

    items.forEach((item) => {
        const link = document.createElement('a');
        link.className = 'pr-search-item d-flex justify-content-between align-items-center px-3 py-2 text-decoration-none';
        link.href = `${baseUrl}?program=${encodeURIComponent(item.key)}`;

        const title = document.createElement('span');
        title.className = 'fw-semibold text-truncate me-2';
        title.textContent = item.fullname;

        const badge = document.createElement('span');
        badge.className = 'badge bg-light text-dark border small flex-shrink-0';
        badge.textContent = item.sourcelabel || item.source;

        link.appendChild(title);
        link.appendChild(badge);
        container.appendChild(link);
    });
    container.classList.remove('d-none');
};

/**
 * Initialize report_programreport DOM listeners.
 *
 * @param {Object} config
 */
export const init = (config = {}) => {
    const selector = document.querySelector('[data-action="program-select"]');
    if (selector && selector.form) {
        selector.addEventListener('change', () => {
            selector.form.submit();
        });
    }

    const searchInput = document.querySelector('[data-action="program-search"]');
    const resultsBox = document.querySelector('[data-region="program-search-results"]');
    const baseUrl = config.baseurl || (window.location.origin + window.location.pathname);

    if (!searchInput || !resultsBox) {
        return;
    }

    let timer = null;
    searchInput.addEventListener('input', () => {
        const query = searchInput.value.trim();
        window.clearTimeout(timer);

        if (query.length < 2) {
            resultsBox.classList.add('d-none');
            resultsBox.innerHTML = '';
            return;
        }

        timer = window.setTimeout(() => {
            Ajax.call([{
                methodname: 'report_programreport_search_programs',
                args: {query: query, limit: 20},
            }])[0].then((items) => {
                renderSearchResults(resultsBox, items, baseUrl);
                return items;
            }).catch(() => {
                resultsBox.classList.add('d-none');
            });
        }, 250);
    });

    searchInput.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            resultsBox.classList.add('d-none');
        }
    });

    document.addEventListener('click', (e) => {
        if (!resultsBox.contains(e.target) && e.target !== searchInput) {
            resultsBox.classList.add('d-none');
        }
    });
};
