/**
 * web/assets/autocomplete.js
 * Autocompletado para caja de búsqueda con debounce de 250 ms,
 * consulta a api/suggest.php, teclado (ArrowUp/ArrowDown/Enter/Escape)
 * y escape seguro de HTML.
 */
(function () {
  'use strict';

  const DEBOUNCE_MS = 250;
  const MIN_CHARS = 2;
  /* Las sugerencias vienen del título completo de la página crawleada.
     Se limpia solo al enviar la búsqueda. */
  const WIKI_SUFFIX_RE = /\s*-\s*Wikipedia,\s*la enciclopedia libre\s*$/i;

  function limpiarSugerencia(text) {
    return String(text).replace(WIKI_SUFFIX_RE, '').trim();
  }

  function escapeHtml(str) {
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function resolveApiUrl() {
    // Soporta ejecución desde / (index.php) o /vistas/resultados.php
    const path = window.location.pathname;
    if (path.includes('/vistas/')) {
      return '../api/suggest.php';
    }
    return 'api/suggest.php';
  }

  function initAutocomplete(input) {
    if (!input || input.dataset.autocompleteInit === 'true') {
      return;
    }
    input.dataset.autocompleteInit = 'true';
    input.setAttribute('autocomplete', 'off');
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('aria-autocomplete', 'list');

    // Contenedor de sugerencias posicionado debajo del input
    const wrapper = document.createElement('div');
    wrapper.className = 'autocomplete-wrapper';
    wrapper.style.position = 'relative';
    wrapper.style.display = input.style.display || 'inline-block';

    input.parentNode.insertBefore(wrapper, input);
    wrapper.appendChild(input);

    const listEl = document.createElement('ul');
    listEl.className = 'autocomplete-list';
    listEl.setAttribute('role', 'listbox');
    listEl.style.position = 'absolute';
    listEl.style.top = '100%';
    listEl.style.left = '0';
    listEl.style.right = '0';
    listEl.style.zIndex = '1000';
    listEl.style.display = 'none';
    listEl.style.margin = '2px 0 0 0';
    listEl.style.padding = '0';
    listEl.style.listStyle = 'none';
    listEl.style.backgroundColor = '#ffffff';
    listEl.style.border = '1px solid #cbd5e1';
    listEl.style.borderRadius = '6px';
    listEl.style.boxShadow = '0 4px 12px rgba(0, 0, 0, 0.08)';
    listEl.style.maxHeight = '260px';
    listEl.style.overflowY = 'auto';

    const listId = 'autocomplete-listbox-' + Math.random().toString(36).slice(2, 9);
    listEl.id = listId;
    input.setAttribute('aria-controls', listId);
    wrapper.appendChild(listEl);

    let items = [];
    let activeIndex = -1;
    let debounceTimer = null;
    let abortController = null;

    function closeList() {
      listEl.style.display = 'none';
      listEl.innerHTML = '';
      items = [];
      activeIndex = -1;
      input.setAttribute('aria-expanded', 'false');
      input.removeAttribute('aria-activedescendant');
    }

    function selectSuggestion(value) {
      input.value = limpiarSugerencia(value);
      closeList();
      input.dispatchEvent(new Event('change', { bubbles: true }));

      // Si el input está dentro de un formulario, envía la búsqueda de inmediato
      if (input.form) {
        if (typeof input.form.requestSubmit === 'function') {
          input.form.requestSubmit();
        } else {
          input.form.submit();
        }
      }
    }

    function updateActiveItem(newIndex) {
      const optionEls = listEl.querySelectorAll('[role="option"]');
      if (!optionEls.length) {
        activeIndex = -1;
        return;
      }

      if (newIndex < 0) {
        activeIndex = optionEls.length - 1;
      } else if (newIndex >= optionEls.length) {
        activeIndex = 0;
      } else {
        activeIndex = newIndex;
      }

      optionEls.forEach((el, idx) => {
        const isSelected = idx === activeIndex;
        el.setAttribute('aria-selected', isSelected ? 'true' : 'false');
        el.style.backgroundColor = isSelected ? '#eff6ff' : '#ffffff';
        el.style.fontWeight = isSelected ? '600' : '400';
        if (isSelected) {
          input.setAttribute('aria-activedescendant', el.id);
          el.scrollIntoView({ block: 'nearest' });
        }
      });
    }

    function renderSuggestions(suggestions) {
      items = Array.isArray(suggestions)
        ? suggestions.filter((s) => typeof s === 'string' && s.trim() !== '')
        : [];
      activeIndex = -1;

      if (!items.length) {
        closeList();
        return;
      }

      listEl.innerHTML = items
        .map((text, idx) => {
          const safeText = escapeHtml(text);
          const optionId = `${listId}-opt-${idx}`;
          return (
            `<li id="${optionId}" role="option" aria-selected="false" ` +
            `data-index="${idx}" ` +
            `style="padding: 8px 12px; cursor: pointer; color: #0f172a; border-bottom: 1px solid #f1f5f9;">` +
            `${safeText}` +
            `</li>`
          );
        })
        .join('');

      listEl.style.display = 'block';
      input.setAttribute('aria-expanded', 'true');
    }

    async function fetchSuggestions(query) {
      if (abortController) {
        abortController.abort();
      }
      abortController = new AbortController();

      const endpoint = `${resolveApiUrl()}?q=${encodeURIComponent(query)}`;

      try {
        const response = await fetch(endpoint, {
          method: 'GET',
          headers: { Accept: 'application/json' },
          signal: abortController.signal,
        });

        if (!response.ok) {
          closeList();
          return;
        }

        const data = await response.json();
        // Soporta tanto ["sug1", "sug2"] como { suggestions: ["sug1"] }
        const list = Array.isArray(data)
          ? data
          : Array.isArray(data?.suggestions)
            ? data.suggestions
            : [];

        renderSuggestions(list);
      } catch (err) {
        if (err.name === 'AbortError') {
          return;
        }
        closeList();
      }
    }

    input.addEventListener('input', () => {
      const value = input.value.trim();

      if (debounceTimer) {
        clearTimeout(debounceTimer);
      }

      if (value.length < MIN_CHARS) {
        if (abortController) {
          abortController.abort();
        }
        closeList();
        return;
      }

      debounceTimer = setTimeout(() => {
        fetchSuggestions(value);
      }, DEBOUNCE_MS);
    });

    input.addEventListener('keydown', (event) => {
      const isOpen = listEl.style.display !== 'none' && items.length > 0;

      if (event.key === 'ArrowDown') {
        if (!isOpen && input.value.trim().length >= MIN_CHARS) {
          fetchSuggestions(input.value.trim());
          return;
        }
        if (isOpen) {
          event.preventDefault();
          updateActiveItem(activeIndex + 1);
        }
      } else if (event.key === 'ArrowUp') {
        if (isOpen) {
          event.preventDefault();
          updateActiveItem(activeIndex - 1);
        }
      } else if (event.key === 'Enter') {
        if (isOpen && activeIndex >= 0 && activeIndex < items.length) {
          event.preventDefault();
          selectSuggestion(items[activeIndex]);
        }
      } else if (event.key === 'Escape') {
        if (isOpen) {
          event.preventDefault();
          closeList();
        }
      }
    });

    // mousedown evita que blur cierre la lista antes del clic
    listEl.addEventListener('mousedown', (event) => {
      const optionEl = event.target.closest('[role="option"]');
      if (!optionEl) {
        return;
      }
      event.preventDefault();
      const idx = Number(optionEl.dataset.index);
      if (!Number.isNaN(idx) && items[idx] !== undefined) {
        selectSuggestion(items[idx]);
      }
    });

    listEl.addEventListener('mousemove', (event) => {
      const optionEl = event.target.closest('[role="option"]');
      if (!optionEl) {
        return;
      }
      const idx = Number(optionEl.dataset.index);
      if (!Number.isNaN(idx) && idx !== activeIndex) {
        updateActiveItem(idx);
      }
    });

    document.addEventListener('click', (event) => {
      if (!wrapper.contains(event.target)) {
        closeList();
      }
    });
  }

  function bootstrap() {
    // Busca cajas típicas de búsqueda; ajusta el selector si P3 usa otro id/name
    const candidates = document.querySelectorAll(
      'input[data-autocomplete], input[name="q"], input#q, input[type="search"]'
    );
    candidates.forEach(initAutocomplete);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootstrap);
  } else {
    bootstrap();
  }
})();