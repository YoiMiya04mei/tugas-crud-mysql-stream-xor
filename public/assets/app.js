'use strict';

(() => {
  const csrfToken = window.APP_CONFIG?.csrfToken || '';

  const state = {
    records: [],
    logs: [],
    viewMode: 'decrypted',
    search: '',
    category: '',
    pendingDeleteId: null,
    inspectingRecord: null,
  };

  const els = {
    announcer: document.getElementById('live-announcer'),
    statusBanner: document.getElementById('status-banner'),
    activeKey: document.getElementById('active-key'),
    toggleActiveKey: document.getElementById('toggle-active-key'),
    btnKeyDefault: document.getElementById('btn-key-default'),
    btnKeySlide: document.getElementById('btn-key-slide'),
    btnKeyWrong: document.getElementById('btn-key-wrong'),
    btnReadRefresh: document.getElementById('btn-read-refresh'),
    btnOpenRotate: document.getElementById('btn-open-rotate'),
    btnSeedData: document.getElementById('btn-seed-data'),
    btnOpenCreate: document.getElementById('btn-open-create'),
    statTotal: document.getElementById('stat-total-records'),
    statMatched: document.getElementById('stat-matched-records'),
    searchForm: document.getElementById('search-form'),
    searchInput: document.getElementById('search-input'),
    recordsTbody: document.getElementById('records-tbody'),
    logsTbody: document.getElementById('logs-tbody'),
    // Tabs
    tabs: Array.from(document.querySelectorAll('[role="tab"]')),
    panels: Array.from(document.querySelectorAll('[role="tabpanel"]')),
    // Simulator
    simForm: document.getElementById('xor-sim-form'),
    simText: document.getElementById('sim-text'),
    simKey: document.getElementById('sim-key'),
    simOutputSummary: document.getElementById('sim-output-summary'),
    simStepsTbody: document.getElementById('sim-steps-tbody'),
    btnLoadSlideExample: document.getElementById('btn-load-slide-example'),
    // CRUD dialog
    crudDialog: document.getElementById('crud-dialog'),
    crudDialogTitle: document.getElementById('crud-dialog-title'),
    crudForm: document.getElementById('crud-form'),
    crudId: document.getElementById('crud-id'),
    crudKode: document.getElementById('crud-kode'),
    crudNama: document.getElementById('crud-nama'),
    crudNik: document.getElementById('crud-nik'),
    crudTelepon: document.getElementById('crud-telepon'),
    crudKesehatan: document.getElementById('crud-kesehatan'),
    crudKeuangan: document.getElementById('crud-keuangan'),
    crudCatatan: document.getElementById('crud-catatan'),
    btnSubmitCrud: document.getElementById('btn-submit-crud'),
    btnCloseCrud: document.getElementById('btn-close-crud'),
    btnCancelCrud: document.getElementById('btn-cancel-crud'),
    // Delete dialog
    deleteDialog: document.getElementById('delete-dialog'),
    deleteTargetCode: document.getElementById('delete-target-code'),
    // Rotate dialog
    rotateDialog: document.getElementById('rotate-dialog'),
    rotateForm: document.getElementById('rotate-form'),
    rotateOldKey: document.getElementById('rotate-old-key'),
    rotateNewKey: document.getElementById('rotate-new-key'),
    btnCloseRotate: document.getElementById('btn-close-rotate'),
    btnCancelRotate: document.getElementById('btn-cancel-rotate'),
    // Inspector dialog
    inspectorDialog: document.getElementById('inspector-dialog'),
    inspectorSubtitle: document.getElementById('inspector-subtitle'),
    inspectorField: document.getElementById('inspector-field'),
    inspectorMeta: document.getElementById('inspector-meta'),
    inspectorTbody: document.getElementById('inspector-tbody'),
    btnCloseInspector: document.getElementById('btn-close-inspector'),
    btnDoneInspector: document.getElementById('btn-done-inspector'),
  };

  /* --------------------------------------------------------------------------
   * Accessible Validation Sync (:user-invalid + fallback + aria-describedby)
   * ----------------------------------------------------------------------- */
  const ValidationSync = (() => {
    const supportsUserInvalid = CSS.supports('selector(:user-invalid)');
    const dirtyState = new WeakMap();
    const flagged = new WeakSet();
    const announced = new WeakSet();
    let announceTimer = null;
    let announcedField = null;

    const linkError = (el, shown) => {
      const errorId = el.dataset.error;
      if (!errorId) return;
      const ids = (el.getAttribute('aria-describedby') || '')
        .split(/\s+/)
        .filter((id) => id && id !== errorId);
      if (shown) ids.push(errorId);
      if (ids.length) el.setAttribute('aria-describedby', ids.join(' '));
      else el.removeAttribute('aria-describedby');
    };

    const spokenText = (node) => {
      const copy = node.cloneNode(true);
      copy.querySelectorAll('[aria-hidden="true"]').forEach((n) => n.remove());
      copy.querySelectorAll('[role="img"][aria-label]').forEach((n) => {
        n.replaceWith(`${n.getAttribute('aria-label')}: `);
      });
      return copy.textContent.replace(/\s+/g, ' ').trim();
    };

    const announceFieldError = (el) => {
      const error = document.getElementById(el.dataset.error || '');
      if (!error || !els.announcer) return;
      const label = el.labels?.[0] ? `${spokenText(el.labels[0])}: ` : '';
      clearTimeout(announceTimer);
      els.announcer.textContent = '';
      announcedField = el;
      announceTimer = setTimeout(() => {
        els.announcer.textContent = label + spokenText(error);
      }, 500);
    };

    const isFieldInvalid = (el) => {
      if (supportsUserInvalid) {
        return el.matches(':user-invalid');
      }
      const st = dirtyState.get(el);
      return Boolean(st?.hasBlurred && !el.validity.valid);
    };

    const syncField = (el, shouldAnnounce = false) => {
      if (!el?.matches?.('input, select, textarea')) return;

      if (!supportsUserInvalid) {
        const st = dirtyState.get(el);
        if (st?.hasBlurred) {
          const valid = el.validity.valid;
          el.classList.toggle('user-invalid-fallback', !valid);
          el.classList.toggle('user-valid-fallback', valid);
        }
      }

      const invalid = isFieldInvalid(el);
      if (invalid) {
        if (shouldAnnounce && !announced.has(el)) {
          announceFieldError(el);
          announced.add(el);
        }
        el.setAttribute('aria-invalid', 'true');
        linkError(el, true);
        flagged.add(el);
      } else if (flagged.has(el) || el.getAttribute('aria-invalid') !== 'true') {
        el.setAttribute('aria-invalid', 'false');
        linkError(el, false);
        flagged.delete(el);
        announced.delete(el);
        if (announcedField === el) {
          clearTimeout(announceTimer);
          if (els.announcer) els.announcer.textContent = '';
        }
      }
    };

    const resetContainer = (root) => {
      root.querySelectorAll('input, select, textarea').forEach((el) => {
        dirtyState.delete(el);
        flagged.delete(el);
        announced.delete(el);
        el.classList.remove('user-invalid-fallback', 'user-valid-fallback');
        el.setAttribute('aria-invalid', 'false');
        linkError(el, false);
      });
    };

    const init = () => {
      document.querySelectorAll('input, select, textarea').forEach((el) => {
        el.setAttribute('aria-invalid', 'false');
      });

      document.addEventListener(
        'blur',
        (e) => {
          const el = e.target;
          if (!el?.matches?.('input, select, textarea')) return;
          const st = dirtyState.get(el) || { hasInteracted: false, hasBlurred: false };
          st.hasBlurred = true;
          dirtyState.set(el, st);
          syncField(el, true);
        },
        true
      );

      document.addEventListener('input', (e) => {
        const el = e.target;
        if (!el?.matches?.('input, select, textarea')) return;
        const st = dirtyState.get(el) || { hasInteracted: false, hasBlurred: false };
        st.hasInteracted = true;
        dirtyState.set(el, st);
        if (el.hasAttribute('aria-invalid')) {
          syncField(el, false);
        }
      });

      document.addEventListener(
        'change',
        (e) => {
          const el = e.target;
          if (!el?.matches?.('input, select, textarea')) return;
          const st = dirtyState.get(el) || { hasInteracted: false, hasBlurred: false };
          st.hasInteracted = true;
          st.hasBlurred = true;
          dirtyState.set(el, st);
          syncField(el, true);
        },
        true
      );

      document.addEventListener(
        'invalid',
        (e) => {
          const el = e.target;
          if (!el?.matches?.('input, select, textarea')) return;
          dirtyState.set(el, { hasInteracted: true, hasBlurred: true });
          announced.add(el);
          syncField(el, false);
        },
        true
      );
    };

    return { init, resetContainer, syncField };
  })();

  /* --------------------------------------------------------------------------
   * Helpers
   * ----------------------------------------------------------------------- */
  function showStatus(message, type = 'success') {
    els.statusBanner.textContent = message;
    els.statusBanner.className = `status-banner is-${type}`;
    els.statusBanner.hidden = false;
    if (els.announcer) {
      els.announcer.textContent = message;
    }
  }

  function getActiveKeyOrWarn() {
    const key = els.activeKey.value;
    if (!key) {
      els.activeKey.reportValidity();
      ValidationSync.syncField(els.activeKey, true);
      els.activeKey.focus();
      showStatus('Kunci Stream XOR wajib diisi sebelum melakukan operasi.', 'error');
      return null;
    }
    return key;
  }

  async function apiPost(payload) {
    const response = await fetch('api.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': csrfToken,
      },
      body: JSON.stringify(payload),
    });

    const data = await response.json();
    if (!response.ok || !data.ok) {
      throw new Error(data.error || `Terjadi kesalahan (HTTP ${response.status}).`);
    }
    return data;
  }

  function createEl(tag, className = '', text = '') {
    const el = document.createElement(tag);
    if (className) el.className = className;
    if (text !== '') el.textContent = text;
    return el;
  }

  /* --------------------------------------------------------------------------
   * Accessible Tabs
   * ----------------------------------------------------------------------- */
  function activateTab(targetTab, moveFocus = false) {
    for (const tab of els.tabs) {
      const selected = tab === targetTab;
      tab.setAttribute('aria-selected', selected ? 'true' : 'false');
      tab.tabIndex = selected ? 0 : -1;
      const panelId = tab.dataset.panel;
      const panel = document.getElementById(panelId);
      if (panel) {
        panel.hidden = !selected;
      }
    }
    targetTab.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    if (moveFocus) {
      targetTab.focus();
    }
  }

  function initTabs() {
    els.tabs.forEach((tab, index) => {
      tab.addEventListener('click', () => activateTab(tab, false));
      tab.addEventListener('keydown', (e) => {
        let nextIndex = null;
        if (e.key === 'ArrowRight') nextIndex = (index + 1) % els.tabs.length;
        else if (e.key === 'ArrowLeft') nextIndex = (index - 1 + els.tabs.length) % els.tabs.length;
        else if (e.key === 'Home') nextIndex = 0;
        else if (e.key === 'End') nextIndex = els.tabs.length - 1;

        if (nextIndex !== null) {
          e.preventDefault();
          activateTab(els.tabs[nextIndex], true);
        }
      });
    });
  }

  /* --------------------------------------------------------------------------
   * Render Tables & Simulation Output (XSS-safe via textContent)
   * ----------------------------------------------------------------------- */
  function buildDataCell(plainValue, cipherValue, isReadable) {
    const td = document.createElement('td');

    if (state.viewMode === 'encrypted') {
      const cipherSpan = createEl('span', 'cell-cipher', cipherValue);
      td.append(cipherSpan);
      return td;
    }

    const plainSpan = createEl('span', isReadable ? 'cell-plain' : 'cell-plain cell-garbled', plainValue);
    td.append(plainSpan);

    if (state.viewMode === 'both') {
      const cipherSpan = createEl('span', 'cell-cipher', cipherValue);
      td.append(cipherSpan);
    }

    return td;
  }

  function renderRecordsTable() {
    els.recordsTbody.replaceChildren();
    const records = state.records;

    els.statTotal.textContent = String(records.length);
    const matchedCount = records.filter((r) => r.key_matched).length;
    els.statMatched.textContent = `${matchedCount}/${records.length}`;

    if (records.length === 0) {
      const tr = document.createElement('tr');
      const td = createEl(
        'td',
        'empty-cell',
        'Belum ada data atau hasil pencarian kosong. Klik "Muat Data Contoh" atau "+ Tambah Data (CREATE)".'
      );
      td.colSpan = 10;
      tr.append(td);
      els.recordsTbody.append(tr);
      return;
    }

    for (const rec of records) {
      const tr = document.createElement('tr');

      const thCode = createEl('th', '', rec.kode_rekam);
      thCode.scope = 'row';
      tr.append(thCode);

      const tdCat = document.createElement('td');
      const catBadge = createEl(
        'span',
        `badge ${rec.kategori_data === 'Spesifik' ? 'badge-spesifik' : 'badge-umum'}`,
        rec.kategori_data
      );
      tdCat.append(catBadge);
      tr.append(tdCat);

      const fields = [
        'nama_lengkap',
        'nik',
        'no_telepon',
        'info_kesehatan',
        'info_keuangan',
        'catatan',
      ];
      for (const f of fields) {
        tr.append(buildDataCell(rec.decrypted[f], rec.encrypted[f], rec.is_readable));
      }

      const tdKeyStatus = document.createElement('td');
      const keyBadge = createEl(
        'span',
        `badge ${rec.key_matched ? 'badge-match' : 'badge-mismatch'}`,
        rec.key_matched ? 'Kunci Cocok' : 'Kunci Salah'
      );
      tdKeyStatus.append(keyBadge);
      tr.append(tdKeyStatus);

      const tdActions = document.createElement('td');
      const actionBox = createEl('div', 'action-stack');

      const btnInspect = createEl('button', 'btn btn-ghost btn-sm', 'Inspeksi XOR');
      btnInspect.type = 'button';
      btnInspect.addEventListener('click', () => openInspector(rec));

      const btnEdit = createEl('button', 'btn btn-outline btn-sm', 'Ubah');
      btnEdit.type = 'button';
      btnEdit.disabled = !rec.key_matched;
      if (!rec.key_matched) {
        btnEdit.title = 'Gunakan kunci yang cocok untuk mengubah data agar plaintext tidak korup.';
      }
      btnEdit.addEventListener('click', () => openEditDialog(rec));

      const btnDelete = createEl('button', 'btn btn-danger btn-sm', 'Hapus');
      btnDelete.type = 'button';
      btnDelete.addEventListener('click', () => openDeleteDialog(rec));

      actionBox.append(btnInspect, btnEdit, btnDelete);
      tdActions.append(actionBox);
      tr.append(tdActions);

      els.recordsTbody.append(tr);
    }
  }

  function renderLogsTable() {
    els.logsTbody.replaceChildren();
    if (!state.logs.length) {
      const tr = document.createElement('tr');
      const td = createEl('td', 'empty-cell', 'Belum ada aktivitas tercatat.');
      td.colSpan = 5;
      tr.append(td);
      els.logsTbody.append(tr);
      return;
    }

    for (const log of state.logs) {
      const tr = document.createElement('tr');
      const thTime = createEl('th', '', log.created_at || '-');
      thTime.scope = 'row';
      tr.append(
        thTime,
        createEl('td', '', log.aksi),
        createEl('td', 'mono', log.kode_rekam || '-'),
        createEl('td', '', log.ringkasan),
        createEl('td', 'mono', log.cuplikan_ciphertext || '-')
      );
      els.logsTbody.append(tr);
    }
  }

  function renderSimulationBoxes(container, items) {
    container.replaceChildren();
    for (const item of items) {
      const box = createEl('div', 'summary-box');
      box.append(
        createEl('span', 'summary-box-label', item.label),
        createEl('span', 'summary-box-value', item.value)
      );
      container.append(box);
    }
  }

  function renderSimulationSteps(tbody, steps) {
    tbody.replaceChildren();
    if (!steps.length) {
      const tr = document.createElement('tr');
      const td = createEl('td', 'empty-cell', 'Tidak ada byte untuk disimulasikan.');
      td.colSpan = 10;
      tr.append(td);
      tbody.append(tr);
      return;
    }

    for (const st of steps) {
      const tr = document.createElement('tr');
      const thIdx = createEl('th', '', String(st.index));
      thIdx.scope = 'row';
      tr.append(
        thIdx,
        createEl('td', '', st.input_label),
        createEl('td', '', String(st.input_dec)),
        createEl('td', '', st.input_bin),
        createEl('td', '', `${st.key_label} (${st.key_dec})`),
        createEl('td', '', st.key_bin),
        createEl('td', '', st.output_bin),
        createEl('td', '', String(st.output_dec)),
        createEl('td', '', st.output_hex),
        createEl('td', '', st.output_label)
      );
      tbody.append(tr);
    }
  }

  /* --------------------------------------------------------------------------
   * Data Operations (CRUD & Simulation)
   * ----------------------------------------------------------------------- */
  async function fetchRecords(logRead = false) {
    const key = getActiveKeyOrWarn();
    if (!key) return;

    try {
      const res = await apiPost({
        action: 'list',
        key,
        search: state.search,
        category: state.category,
        log_read: logRead,
      });
      state.records = res.records || [];
      state.logs = res.logs || [];
      renderRecordsTable();
      renderLogsTable();

      const mismatched = state.records.filter((r) => !r.key_matched).length;
      if (logRead) {
        if (mismatched > 0) {
          showStatus(
            `READ selesai: ${mismatched} dari ${state.records.length} record memiliki kunci tidak cocok (hasil dekripsi tampak acak).`,
            'warning'
          );
        } else {
          showStatus(
            `READ berhasil: ${state.records.length} record didekripsi dari MySQL dengan kunci aktif.`,
            'success'
          );
        }
      }
    } catch (err) {
      showStatus(err.message, 'error');
    }
  }

  async function runSimulator() {
    const mode = els.simForm.querySelector('input[name="sim_mode"]:checked')?.value || 'encrypt';
    const text = els.simText.value;
    const key = els.simKey.value;

    if (!els.simForm.checkValidity()) {
      els.simForm.reportValidity();
      const firstInvalid = els.simForm.querySelector(':invalid');
      firstInvalid?.focus();
      return;
    }

    try {
      const res = await apiPost({
        action: 'inspect_xor',
        mode,
        text,
        key,
      });
      const sim = res.simulation;
      const summaryItems =
        sim.mode === 'encrypt'
          ? [
              { label: 'Plaintext', value: sim.plaintext },
              { label: 'Kunci (Keystream)', value: sim.key },
              { label: 'Ciphertext Base64 (Disimpan ke MySQL)', value: sim.ciphertext_base64 },
              { label: 'Ciphertext Hex', value: sim.ciphertext_hex },
              { label: 'Panjang Data', value: `${sim.byte_length} byte` },
            ]
          : [
              { label: 'Ciphertext Base64', value: sim.ciphertext_base64 },
              { label: 'Kunci (Keystream)', value: sim.key },
              {
                label: sim.is_valid_utf8 ? 'Hasil Dekripsi Plaintext' : 'Hasil Dekripsi (Non-UTF8 / Kunci Salah)',
                value: sim.plaintext,
              },
              { label: 'Ciphertext Hex', value: sim.ciphertext_hex },
              { label: 'Panjang Data', value: `${sim.byte_length} byte` },
            ];

      renderSimulationBoxes(els.simOutputSummary, summaryItems);
      renderSimulationSteps(els.simStepsTbody, sim.steps || []);
    } catch (err) {
      showStatus(err.message, 'error');
    }
  }

  /* --------------------------------------------------------------------------
   * Modals: Create / Update, Delete, Rotate Key, Inspector
   * ----------------------------------------------------------------------- */
  function openCreateDialog() {
    if (!getActiveKeyOrWarn()) return;
    ValidationSync.resetContainer(els.crudForm);
    els.crudForm.reset();
    els.crudId.value = '';
    els.crudKode.readOnly = false;
    els.crudDialogTitle.textContent = 'Tambah Data Pribadi (CREATE + Enkripsi Stream XOR)';
    els.btnSubmitCrud.textContent = 'Enkripsi & Simpan ke MySQL';
    els.crudDialog.showModal();
  }

  function openEditDialog(record) {
    if (!getActiveKeyOrWarn()) return;
    ValidationSync.resetContainer(els.crudForm);
    els.crudId.value = String(record.id);
    els.crudKode.value = record.kode_rekam;
    els.crudKode.readOnly = true;

    const catRadio = els.crudForm.querySelector(
      `input[name="kategori_data"][value="${record.kategori_data}"]`
    );
    if (catRadio) catRadio.checked = true;

    els.crudNama.value = record.decrypted.nama_lengkap;
    els.crudNik.value = record.decrypted.nik;
    els.crudTelepon.value = record.decrypted.no_telepon;
    els.crudKesehatan.value = record.decrypted.info_kesehatan;
    els.crudKeuangan.value = record.decrypted.info_keuangan;
    els.crudCatatan.value = record.decrypted.catatan;

    els.crudDialogTitle.textContent = `Ubah Data ${record.kode_rekam} (UPDATE + Enkripsi Ulang)`;
    els.btnSubmitCrud.textContent = 'Enkripsi Ulang & Perbarui';
    els.crudDialog.showModal();
  }

  function openDeleteDialog(record) {
    state.pendingDeleteId = record.id;
    els.deleteTargetCode.textContent = `${record.kode_rekam} (${record.is_readable ? record.decrypted.nama_lengkap : 'Terenkripsi'})`;
    els.deleteDialog.showModal();
  }

  async function renderInspectorForField(field) {
    const record = state.inspectingRecord;
    if (!record) return;
    const key = getActiveKeyOrWarn();
    if (!key) return;

    try {
      const cipherBase64 = record.encrypted[field] || '';
      const res = await apiPost({
        action: 'inspect_xor',
        mode: 'decrypt',
        text: cipherBase64,
        key,
      });
      const sim = res.simulation;

      renderSimulationBoxes(els.inspectorMeta, [
        { label: 'Kolom Database', value: `${field}_enc` },
        { label: 'Ciphertext Base64 (MySQL)', value: sim.ciphertext_base64 },
        { label: 'Ciphertext Hex', value: sim.ciphertext_hex },
        { label: 'Hasil Dekripsi Saat Ini', value: sim.plaintext },
      ]);

      els.inspectorTbody.replaceChildren();
      for (const st of sim.steps || []) {
        const tr = document.createElement('tr');
        const thIdx = createEl('th', '', String(st.index));
        thIdx.scope = 'row';
        tr.append(
          thIdx,
          createEl('td', '', st.output_label),
          createEl('td', '', st.output_bin),
          createEl('td', '', `${st.key_label} (${st.key_dec})`),
          createEl('td', '', st.key_bin),
          createEl('td', '', st.input_bin),
          createEl('td', '', String(st.input_dec)),
          createEl('td', '', st.input_hex || st.input_dec.toString(16).toUpperCase().padStart(2, '0')),
          createEl('td', '', st.input_label)
        );
        els.inspectorTbody.append(tr);
      }
    } catch (err) {
      showStatus(err.message, 'error');
    }
  }

  function openInspector(record) {
    state.inspectingRecord = record;
    els.inspectorSubtitle.textContent = `Kode Rekam ${record.kode_rekam} — Status Kunci: ${
      record.key_matched ? 'Cocok' : 'Tidak Cocok'
    }`;
    els.inspectorField.value = 'nama_lengkap';
    els.inspectorDialog.showModal();
    renderInspectorForField('nama_lengkap');
  }

  /* --------------------------------------------------------------------------
   * Event Bindings
   * ----------------------------------------------------------------------- */
  function bindEvents() {
    // Toggle Secret Key visibility
    els.toggleActiveKey.addEventListener('click', () => {
      const isHidden = els.activeKey.type === 'password';
      els.activeKey.type = isHidden ? 'text' : 'password';
      els.toggleActiveKey.setAttribute('aria-pressed', String(isHidden));
      els.toggleActiveKey.textContent = isHidden ? 'Sembunyikan' : 'Lihat';
      els.toggleActiveKey.setAttribute(
        'aria-label',
        isHidden ? 'Sembunyikan kunci rahasia' : 'Tampilkan kunci rahasia'
      );
    });

    // Presets
    els.btnKeyDefault.addEventListener('click', () => {
      els.activeKey.value = 'UNSIA-KRIPTO-2026';
      ValidationSync.syncField(els.activeKey, false);
      fetchRecords(true);
    });
    els.btnKeySlide.addEventListener('click', () => {
      els.activeKey.value = 'XMCKL';
      ValidationSync.syncField(els.activeKey, false);
      fetchRecords(true);
    });
    els.btnKeyWrong.addEventListener('click', () => {
      els.activeKey.value = 'KUNCI-SALAH-123';
      ValidationSync.syncField(els.activeKey, false);
      fetchRecords(true);
    });

    els.btnReadRefresh.addEventListener('click', () => fetchRecords(true));

    els.btnSeedData.addEventListener('click', async () => {
      const key = getActiveKeyOrWarn();
      if (!key) return;
      els.btnSeedData.disabled = true;
      try {
        const res = await apiPost({ action: 'seed', key });
        showStatus(res.message, 'success');
        await fetchRecords(false);
      } catch (err) {
        showStatus(err.message, 'error');
      } finally {
        els.btnSeedData.disabled = false;
      }
    });

    // Search & filter
    els.searchForm.addEventListener('submit', (e) => {
      e.preventDefault();
      state.search = els.searchInput.value.trim();
      state.category =
        els.searchForm.querySelector('input[name="filter_category"]:checked')?.value || '';
      fetchRecords(false);
    });

    // View mode switching
    document.querySelectorAll('input[name="view_mode"]').forEach((radio) => {
      radio.addEventListener('change', (e) => {
        state.viewMode = e.target.value;
        renderRecordsTable();
      });
    });

    // Create / Update form submit
    els.btnOpenCreate.addEventListener('click', openCreateDialog);
    els.btnCloseCrud.addEventListener('click', () => els.crudDialog.close('cancel'));
    els.btnCancelCrud.addEventListener('click', () => els.crudDialog.close('cancel'));

    els.crudForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const key = getActiveKeyOrWarn();
      if (!key) return;

      if (!els.crudForm.checkValidity()) {
        els.crudForm.reportValidity();
        const firstInvalid = els.crudForm.querySelector(':invalid');
        firstInvalid?.focus();
        return;
      }

      const id = Number(els.crudId.value || '0');
      const payload = {
        action: id > 0 ? 'update' : 'create',
        id: id > 0 ? id : undefined,
        key,
        data: {
          kode_rekam: els.crudKode.value.trim(),
          kategori_data:
            els.crudForm.querySelector('input[name="kategori_data"]:checked')?.value || 'Spesifik',
          nama_lengkap: els.crudNama.value.trim(),
          nik: els.crudNik.value.trim(),
          no_telepon: els.crudTelepon.value.trim(),
          info_kesehatan: els.crudKesehatan.value.trim(),
          info_keuangan: els.crudKeuangan.value.trim(),
          catatan: els.crudCatatan.value.trim(),
        },
      };

      els.btnSubmitCrud.disabled = true;
      try {
        const res = await apiPost(payload);
        els.crudDialog.close('saved');
        showStatus(res.message, 'success');
        await fetchRecords(false);
      } catch (err) {
        showStatus(err.message, 'error');
      } finally {
        els.btnSubmitCrud.disabled = false;
      }
    });

    // Delete dialog close listener (reads & resets returnValue per guide)
    els.deleteDialog.addEventListener('close', async () => {
      const decision = els.deleteDialog.returnValue;
      els.deleteDialog.returnValue = '';
      const targetId = state.pendingDeleteId;
      state.pendingDeleteId = null;

      if (decision !== 'confirm' || !targetId) return;

      try {
        const res = await apiPost({ action: 'delete', id: targetId });
        showStatus(res.message, 'success');
        await fetchRecords(false);
      } catch (err) {
        showStatus(err.message, 'error');
      }
    });

    // Rotate Key modal
    els.btnOpenRotate.addEventListener('click', () => {
      ValidationSync.resetContainer(els.rotateForm);
      els.rotateOldKey.value = els.activeKey.value;
      els.rotateNewKey.value = '';
      els.rotateDialog.showModal();
    });
    els.btnCloseRotate.addEventListener('click', () => els.rotateDialog.close('cancel'));
    els.btnCancelRotate.addEventListener('click', () => els.rotateDialog.close('cancel'));

    els.rotateForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (!els.rotateForm.checkValidity()) {
        els.rotateForm.reportValidity();
        const firstInvalid = els.rotateForm.querySelector(':invalid');
        firstInvalid?.focus();
        return;
      }

      const oldKey = els.rotateOldKey.value;
      const newKey = els.rotateNewKey.value;
      const submitBtn = els.rotateForm.querySelector('button[type="submit"]');
      submitBtn.disabled = true;

      try {
        const res = await apiPost({
          action: 'rotate_key',
          old_key: oldKey,
          new_key: newKey,
        });
        els.activeKey.value = newKey;
        els.rotateDialog.close('rotated');
        showStatus(res.message, 'success');
        await fetchRecords(false);
      } catch (err) {
        showStatus(err.message, 'error');
      } finally {
        submitBtn.disabled = false;
      }
    });

    // Inspector modal
    els.inspectorField.addEventListener('change', (e) => {
      renderInspectorForField(e.target.value);
    });
    els.btnCloseInspector.addEventListener('click', () => els.inspectorDialog.close('close'));
    els.btnDoneInspector.addEventListener('click', () => els.inspectorDialog.close('close'));

    // Simulator form
    els.simForm.addEventListener('submit', (e) => {
      e.preventDefault();
      runSimulator();
    });
    els.btnLoadSlideExample.addEventListener('click', () => {
      const encRadio = els.simForm.querySelector('input[name="sim_mode"][value="encrypt"]');
      if (encRadio) encRadio.checked = true;
      els.simText.value = 'HELLO';
      els.simKey.value = 'XMCKL';
      ValidationSync.syncField(els.simText, false);
      ValidationSync.syncField(els.simKey, false);
      runSimulator();
    });
  }

  /* --------------------------------------------------------------------------
   * Init
   * ----------------------------------------------------------------------- */
  ValidationSync.init();
  initTabs();
  bindEvents();
  fetchRecords(false);
  runSimulator();
})();
