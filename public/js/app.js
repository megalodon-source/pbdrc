/**
 * PBDRC Turnamen Badminton Internal — Frontend SPA (Vanilla JS)
 */
(function () {
    'use strict';

    const Api = window.PBDRCApi;
    const Scoring = window.PBDRCScoring;

    const UI_CFG = Object.freeze({
        MEMBER_API_BASE: '/api/members/',
        MEMBER_NAME_MAX_LEN: 60,
        HTTP_METHOD_PUT: 'PUT',
        HTTP_METHOD_DELETE: 'DELETE',
        KEY_ENTER: 'Enter',
        KEY_ESCAPE: 'Escape',
        ACTION_EDIT: 'edit',
        ACTION_DELETE: 'delete',
        ACTION_SAVE_EDIT: 'save-edit',
        ACTION_CANCEL_EDIT: 'cancel-edit',
        LABEL_BTN_EDIT: '✏️',
        LABEL_BTN_DELETE: '🗑️',
        ARIA_EDIT_PREFIX: 'Edit ',
        ARIA_DELETE_PREFIX: 'Hapus ',
        LABEL_BTN_SAVE: 'Simpan',
        LABEL_BTN_CANCEL: 'Batal',
        LABEL_BTN_READY: '⚡ Siap Main',
        LABEL_BTN_REST: '☕ Istirahat',
        CONFIRM_CANCEL_MATCH: 'Batalkan match ini? Skor yang sudah dimasukkan akan hilang.',
        CONFIRM_REDRAW_WITH_SCORE: 'Undi ulang akan membuang skor match ini. Lanjutkan?',
        CONFIRM_DELETE_PREFIX: 'Hapus anggota "',
        CONFIRM_DELETE_SUFFIX: '"? Anggota tidak akan muncul lagi di daftar hadir dan undian, tapi riwayat match dan poin yang sudah tercatat tetap tersimpan.',
        TOAST_RENAMED_PREFIX: 'Nama anggota diubah menjadi "',
        TOAST_RENAMED_SUFFIX: '".',
        TOAST_DELETED_PREFIX: 'Anggota "',
        TOAST_DELETED_SUFFIX: '" dihapus.',
        ERR_NAME_REQUIRED: 'Nama anggota wajib diisi.',
        ERR_RENAME_FAILED: 'Gagal mengubah nama anggota.',
        ERR_DELETE_FAILED: 'Gagal menghapus anggota.',
        ERR_REQUEST_PREFIX: 'Permintaan gagal (HTTP ',
        ERR_REQUEST_SUFFIX: ')',
        MIN_SCORE_FOR_REDRAW_CONFIRM: 0,
        MIN_MEMBERS_TO_HIDE_HOWTO: 0,
        FORMATION_DRAW: 'draw',
        FORMATION_MANUAL: 'manual',
        MIN_READY_PLAYERS: 4,
        MANUAL_SLOT_COUNT: 4,
        MANUAL_PLACEHOLDER: 'Pilih pemain',
        TOAST_MANUAL_STARTED: 'Match manual dimulai!'
    });

    const state = {
        activeView: 'main',
        today: '',
        eventVersion: 0,
        members: [],
        attendance: {},       // member_id -> { present: 0|1, resting: 0|1 }
        leaderboard: {
            pairs: [],
            individuals: []
        },
        history: {
            matches: [],
            dates: [],
            filterDate: ''    // '' = semua hari
        },
        liveMatch: null,
        scoreMode: 'live',    // 'live' | 'final'
        formationMode: 'draw', // 'draw' | 'manual'
        manualSelection: ['', '', '', ''], // slot 0-1 Tim A, slot 2-3 Tim B
        lastSavedSummary: null,
        editingMemberId: null,
        editingDraftName: '',
        editingError: '',
        busy: false
    };

    async function memberApiRequest(url, method, bodyObj) {
        const opts = {
            method: method,
            headers: { 'Accept': 'application/json' },
            cache: 'no-store'
        };
        if (bodyObj !== undefined) {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(bodyObj);
        }
        const response = await fetch(url, opts);
        let data = null;
        try {
            data = await response.json();
        } catch (e) {
            data = null;
        }
        if (!response.ok) {
            const msg = (data && data.error)
                ? data.error
                : (UI_CFG.ERR_REQUEST_PREFIX + response.status + UI_CFG.ERR_REQUEST_SUFFIX);
            const err = new Error(msg);
            err.status = response.status;
            throw err;
        }
        return data;
    }

    let sseStream = null;
    let liveSyncTimer = null;

    // --- DOM helpers ---
    function $(id) {
        return document.getElementById(id);
    }

    function escapeHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function showToast(message, isError) {
        const container = $('toast-container');
        if (!container) return;
        const el = document.createElement('div');
        el.className = 'toast' + (isError ? ' toast-error' : '');
        el.textContent = message;
        container.appendChild(el);
        setTimeout(function () {
            if (el.parentNode) el.parentNode.removeChild(el);
        }, 3200);
    }

    function formatDateId(isoDate) {
        if (!isoDate) return '-';
        const parts = isoDate.split('-');
        if (parts.length !== 3) return isoDate;
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        const mIdx = parseInt(parts[1], 10) - 1;
        return parseInt(parts[2], 10) + ' ' + (months[mIdx] || parts[1]) + ' ' + parts[0];
    }

    function formatPairNames(teamArr) {
        if (!Array.isArray(teamArr) || teamArr.length < 2) return '-';
        return teamArr[0].name + ' & ' + teamArr[1].name;
    }

    function getAttendanceStats() {
        let presentCount = 0;
        let readyCount = 0;
        let restingCount = 0;
        const presentMembers = [];

        state.members.forEach(function (m) {
            const att = state.attendance[m.id] || { present: 0, resting: 0 };
            if (att.present === 1) {
                presentCount++;
                presentMembers.push({
                    id: m.id,
                    name: m.name,
                    resting: att.resting === 1
                });
                if (att.resting === 1) {
                    restingCount++;
                } else {
                    readyCount++;
                }
            }
        });

        return {
            total: state.members.length,
            presentCount: presentCount,
            readyCount: readyCount,
            restingCount: restingCount,
            presentMembers: presentMembers
        };
    }

    // --- Navigation ---
    function switchView(viewName) {
        state.activeView = viewName;
        document.querySelectorAll('.view').forEach(function (sec) {
            sec.classList.toggle('active', sec.id === 'view-' + viewName);
        });
        document.querySelectorAll('.nav-item').forEach(function (btn) {
            btn.classList.toggle('active', btn.getAttribute('data-view') === viewName);
        });
        window.scrollTo({ top: 0, behavior: 'auto' });
    }

    // --- Data Sync ---
    async function refreshAll(flashLeaderboard) {
        try {
            const data = await Api.getBootstrap();
            const prevPairJson = JSON.stringify(state.leaderboard.pairs);

            state.today = data.today;
            state.eventVersion = Number(data.event_version || 0);
            state.members = data.members || [];

            const attMap = {};
            (data.attendance || []).forEach(function (row) {
                attMap[row.member_id] = {
                    present: Number(row.present) === 1 ? 1 : 0,
                    resting: Number(row.resting) === 1 ? 1 : 0
                };
            });
            state.attendance = attMap;

            state.leaderboard = data.leaderboard || { pairs: [], individuals: [] };
            state.history.dates = (data.history && data.history.dates) ? data.history.dates : [];

            if (state.history.filterDate) {
                const filtered = await Api.getMatches(state.history.filterDate);
                state.history.matches = filtered.matches || [];
            } else {
                state.history.matches = (data.history && data.history.matches) ? data.history.matches : [];
            }

            state.liveMatch = data.live_match || null;

            renderAll();

            if (flashLeaderboard && JSON.stringify(state.leaderboard.pairs) !== prevPairJson) {
                const card = $('leaderboard-pairs-card');
                if (card) {
                    card.classList.remove('flash-update');
                    void card.offsetWidth;
                    card.classList.add('flash-update');
                }
            }
        } catch (err) {
            showToast(err.message || 'Gagal memuat data server', true);
        }
    }

    function scheduleLiveSync() {
        if (liveSyncTimer) clearTimeout(liveSyncTimer);
        liveSyncTimer = setTimeout(function () {
            liveSyncTimer = null;
            Api.saveLiveMatch(state.liveMatch).catch(function () {
                /* silent retry on next action */
            });
        }, 120);
    }

    // --- Renderers ---
    function renderAll() {
        renderHeader();
        renderDrawAndMatch();
        renderAttendance();
        renderLeaderboard();
        renderHistory();
    }

    function renderHeader() {
        const stats = getAttendanceStats();
        const el = $('header-date-summary');
        if (el) {
            el.textContent = formatDateId(state.today) + ' · ' + stats.presentCount + ' hadir · ' + stats.readyCount + ' siap';
        }
    }

    function renderSseStatus(status) {
        const badge = $('sse-badge');
        const label = $('sse-label');
        if (!badge || !label) return;
        badge.classList.remove('sse-live', 'sse-connecting', 'sse-offline');
        if (status === 'live') {
            badge.classList.add('sse-live');
            label.textContent = 'Live';
        } else if (status === 'offline') {
            badge.classList.add('sse-offline');
            label.textContent = 'Offline';
        } else {
            badge.classList.add('sse-connecting');
            label.textContent = 'Menghubungkan';
        }
    }

    let lastManualPanelSignature = '';

    function renderFormationPanel(stats) {
        const isManual = state.formationMode === UI_CFG.FORMATION_MANUAL;
        const btnDraw = $('formation-btn-draw');
        const btnManual = $('formation-btn-manual');
        btnDraw.classList.toggle('active', !isManual);
        btnDraw.setAttribute('aria-selected', String(!isManual));
        btnManual.classList.toggle('active', isManual);
        btnManual.setAttribute('aria-selected', String(isManual));
        $('formation-panel-draw').classList.toggle('hidden', isManual);
        $('formation-panel-manual').classList.toggle('hidden', !isManual);
        if (!isManual) {
            lastManualPanelSignature = '';
            return;
        }

        const readyPlayers = stats.presentMembers.filter(function (p) { return !p.resting; });
        const readyIds = readyPlayers.map(function (p) { return p.id; });

        // Buang pilihan yang sudah tidak siap lagi atau terduplikat antar slot
        const seen = {};
        state.manualSelection = state.manualSelection.map(function (id) {
            if (!id || readyIds.indexOf(id) === -1 || seen[id]) return '';
            seen[id] = true;
            return id;
        });

        const signature = readyIds.join(',') + '|' + state.manualSelection.join(',');
        if (signature === lastManualPanelSignature) return;
        lastManualPanelSignature = signature;

        document.querySelectorAll('.manual-player-select').forEach(function (select) {
            const slot = Number(select.getAttribute('data-manual-slot'));
            const selectedElsewhere = state.manualSelection.filter(function (id, idx) {
                return id !== '' && idx !== slot;
            });
            const options = ['<option value="">' + escapeHtml(UI_CFG.MANUAL_PLACEHOLDER) + '</option>'];
            readyPlayers.forEach(function (p) {
                if (selectedElsewhere.indexOf(p.id) !== -1) return;
                const selectedAttr = state.manualSelection[slot] === p.id ? ' selected' : '';
                options.push('<option value="' + escapeHtml(p.id) + '"' + selectedAttr + '>' + escapeHtml(p.name) + '</option>');
            });
            select.innerHTML = options.join('');
            select.value = state.manualSelection[slot];
        });

        const filledCount = state.manualSelection.filter(function (id) { return id !== ''; }).length;
        $('btn-start-manual').disabled =
            filledCount !== UI_CFG.MANUAL_SLOT_COUNT || readyPlayers.length < UI_CFG.MIN_READY_PLAYERS;
    }

    function renderDrawAndMatch() {
        const stats = getAttendanceStats();

        // U-03: Tampilkan kartu "Cara Main (3 langkah)" saat belum ada anggota, sembunyikan setelah anggota pertama ditambahkan
        const howtoCard = $('howto-card');
        if (howtoCard) {
            howtoCard.classList.toggle('hidden', state.members.length > UI_CFG.MIN_MEMBERS_TO_HIDE_HOWTO);
        }

        // Last saved match banner
        const banner = $('last-match-banner');
        if (state.lastSavedSummary && !state.liveMatch) {
            banner.classList.remove('hidden');
            banner.innerHTML =
                '<p class="banner-title">✅ Hasil Match Tersimpan!</p>' +
                '<p class="banner-desc">' + escapeHtml(state.lastSavedSummary) + '</p>' +
                '<button type="button" class="btn btn-primary btn-block" id="btn-draw-after-save">🎲 Undi Tim Baru</button>';
            const btnAfter = $('btn-draw-after-save');
            if (btnAfter) {
                btnAfter.addEventListener('click', function () { handleDrawTeam(false); });
            }
        } else {
            banner.classList.add('hidden');
            banner.innerHTML = '';
        }

        // Ready / Rest player chips right on Draw view
        $('draw-ready-subtitle').textContent =
            stats.presentCount + ' hadir · ' + stats.readyCount + ' siap main' +
            (stats.restingCount > 0 ? (' · ' + stats.restingCount + ' istirahat') : '');

        const chipsArea = $('draw-players-area');
        if (stats.total === 0) {
            chipsArea.innerHTML = '<div class="empty-state">Belum ada anggota. Tambah anggota dulu di tab <strong>Hadir</strong>.</div>';
            $('draw-rest-hint').classList.add('hidden');
        } else if (stats.presentCount === 0) {
            chipsArea.innerHTML = '<div class="empty-state">Belum ada pemain yang ditandai hadir hari ini. Pilih di tab <strong>Hadir</strong>.</div>';
            $('draw-rest-hint').classList.add('hidden');
        } else {
            $('draw-rest-hint').classList.remove('hidden');
            chipsArea.innerHTML = stats.presentMembers.map(function (p) {
                const cls = p.resting ? 'player-chip is-resting' : 'player-chip';
                const statusTxt = p.resting ? 'Istirahat' : 'Siap';
                return '<button type="button" class="' + cls + '" data-toggle-rest="' + escapeHtml(p.id) + '">' +
                    '<span>' + escapeHtml(p.name) + '</span>' +
                    '<span class="chip-status">· ' + statusTxt + '</span>' +
                    '</button>';
            }).join('');

            chipsArea.querySelectorAll('[data-toggle-rest]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const memberId = btn.getAttribute('data-toggle-rest');
                    const att = state.attendance[memberId] || { present: 1, resting: 0 };
                    handleToggleAttendance(memberId, 1, att.resting === 1 ? 0 : 1);
                });
            });
        }

        const idleCard = $('draw-idle-card');
        const activePanel = $('active-match-panel');
        const errBox = $('draw-error-box');

        if (!state.liveMatch) {
            idleCard.classList.remove('hidden');
            activePanel.classList.add('hidden');

            // Informative warning if cannot draw yet (still allow clicking button to show explicit feedback)
            let warn = '';
            if (stats.total === 0) {
                warn = 'Belum ada anggota. Tambah anggota dulu di tab Hadir.';
            } else if (stats.presentCount > 0 && stats.readyCount === 0) {
                warn = 'Semua pemain hadir sedang istirahat. Aktifkan minimal 4 pemain ke Siap Main.';
            } else if (stats.readyCount < UI_CFG.MIN_READY_PLAYERS) {
                warn = 'Butuh minimal ' + UI_CFG.MIN_READY_PLAYERS + ' pemain siap main (saat ini siap: ' + stats.readyCount + ' orang).';
            }

            if (warn) {
                errBox.textContent = warn;
                errBox.classList.remove('hidden');
            } else {
                errBox.classList.add('hidden');
            }

            renderFormationPanel(stats);
            return;
        }

        // Active match exists
        idleCard.classList.add('hidden');
        activePanel.classList.remove('hidden');

        const lm = state.liveMatch;
        const nameA = formatPairNames(lm.team_a);
        const nameB = formatPairNames(lm.team_b);

        $('active-team-a').textContent = nameA;
        $('active-team-b').textContent = nameB;

        const waitBox = $('active-waiting-box');
        if (Array.isArray(lm.waiting) && lm.waiting.length > 0) {
            waitBox.classList.remove('hidden');
            waitBox.innerHTML = '<strong>Menunggu giliran berikutnya (tetap siap main):</strong> ' +
                lm.waiting.map(function (w) { return escapeHtml(w.name); }).join(', ');
        } else {
            waitBox.classList.add('hidden');
            waitBox.innerHTML = '';
        }

        // Mode switcher
        const isLiveMode = state.scoreMode === 'live';
        $('mode-btn-live').classList.toggle('active', isLiveMode);
        $('mode-btn-live').setAttribute('aria-selected', isLiveMode ? 'true' : 'false');
        $('mode-btn-final').classList.toggle('active', !isLiveMode);
        $('mode-btn-final').setAttribute('aria-selected', !isLiveMode ? 'true' : 'false');
        $('panel-score-live').classList.toggle('hidden', !isLiveMode);
        $('panel-score-final').classList.toggle('hidden', isLiveMode);

        // Update labels in both modes
        $('live-label-a').textContent = nameA;
        $('live-label-b').textContent = nameB;
        $('label-set1-a').textContent = 'Tim A (' + nameA + ')';
        $('label-set1-b').textContent = 'Tim B (' + nameB + ')';
        $('label-set2-a').textContent = 'Tim A (' + nameA + ')';
        $('label-set2-b').textContent = 'Tim B (' + nameB + ')';

        renderLiveScoreboard(lm);
        validateFinalFormInputs();
    }

    function renderLiveScoreboard(lm) {
        const curSet = Number(lm.current_set) === 2 ? 2 : 1;
        const sA = curSet === 1 ? Number(lm.set1_a || 0) : Number(lm.set2_a || 0);
        const sB = curSet === 1 ? Number(lm.set1_b || 0) : Number(lm.set2_b || 0);
        const set1Done = Scoring.isSetFinished(Number(lm.set1_a || 0), Number(lm.set1_b || 0));
        const curDone = Scoring.isSetFinished(sA, sB);
        const deuceNow = Scoring.isDeuceActive(sA, sB);

        $('live-set-indicator').textContent = 'Set ' + curSet + ' dari 2';
        $('live-deuce-badge').classList.toggle('hidden', !deuceNow);

        // Locked Set 1 summary when on Set 2
        const set1SummaryEl = $('live-set1-summary');
        if (curSet === 2 && set1Done) {
            const w1 = Number(lm.set1_a) > Number(lm.set1_b) ? 'Tim A' : 'Tim B';
            set1SummaryEl.classList.remove('hidden');
            set1SummaryEl.textContent = '🔒 Set 1 selesai (terkunci): Tim A ' + lm.set1_a + ' - ' + lm.set1_b + ' Tim B (' + w1 + ' menang)';
        } else {
            set1SummaryEl.classList.add('hidden');
        }

        $('live-score-a').textContent = String(sA);
        $('live-score-b').textContent = String(sB);

        // F3 edge case: set yang sudah selesai tidak bisa diubah skor live-nya lagi
        $('btn-live-plus-a').disabled = curDone;
        $('btn-live-plus-b').disabled = curDone;
        $('btn-live-minus-a').disabled = curDone || sA <= 0;
        $('btn-live-minus-b').disabled = curDone || sB <= 0;

        const finishBox = $('live-set-finished-box');
        const finishMsg = $('live-finish-msg');
        const finishActions = $('live-finish-actions');

        if (!curDone) {
            finishBox.classList.add('hidden');
            finishActions.innerHTML = '';
            return;
        }

        finishBox.classList.remove('hidden');

        if (curSet === 1) {
            const w1Label = sA > sB ? 'Tim A' : 'Tim B';
            finishMsg.textContent = 'Set 1 selesai! ' + w1Label + ' menang (' + sA + '-' + sB + ') dan meraih +1 poin untuk pasangannya.';
            finishActions.innerHTML =
                '<button type="button" class="btn btn-primary btn-lg btn-block" id="btn-live-next-set">Lanjut ke Set 2 →</button>' +
                '<button type="button" class="btn btn-secondary btn-block" id="btn-live-save-one-set">Simpan 1 Set Saja (Pengecualian)</button>';

            $('btn-live-next-set').addEventListener('click', function () {
                state.liveMatch.set1_locked = true;
                state.liveMatch.current_set = 2;
                renderDrawAndMatch();
                scheduleLiveSync();
            });

            $('btn-live-save-one-set').addEventListener('click', function () {
                submitMatchToBackend({
                    date: state.liveMatch.date || state.today,
                    team_a_1: state.liveMatch.team_a[0].id,
                    team_a_2: state.liveMatch.team_a[1].id,
                    team_b_1: state.liveMatch.team_b[0].id,
                    team_b_2: state.liveMatch.team_b[1].id,
                    set_count: 1,
                    set1_a: Number(state.liveMatch.set1_a),
                    set1_b: Number(state.liveMatch.set1_b),
                    set2_a: null,
                    set2_b: null
                });
            });
        } else {
            const summary = Scoring.summarizeMatch(
                2,
                Number(state.liveMatch.set1_a),
                Number(state.liveMatch.set1_b),
                Number(state.liveMatch.set2_a),
                Number(state.liveMatch.set2_b)
            );
            finishMsg.textContent = 'Match 2 Set selesai! ' + (summary.valid ? summary.label : '');
            finishActions.innerHTML =
                '<button type="button" class="btn btn-primary btn-xl btn-block" id="btn-live-save-two-sets">Simpan Hasil Match (2 Set)</button>';

            $('btn-live-save-two-sets').addEventListener('click', function () {
                submitMatchToBackend({
                    date: state.liveMatch.date || state.today,
                    team_a_1: state.liveMatch.team_a[0].id,
                    team_a_2: state.liveMatch.team_a[1].id,
                    team_b_1: state.liveMatch.team_b[0].id,
                    team_b_2: state.liveMatch.team_b[1].id,
                    set_count: 2,
                    set1_a: Number(state.liveMatch.set1_a),
                    set1_b: Number(state.liveMatch.set1_b),
                    set2_a: Number(state.liveMatch.set2_a),
                    set2_b: Number(state.liveMatch.set2_b)
                });
            });
        }
    }

    function renderAttendance() {
        const stats = getAttendanceStats();
        $('attendance-summary').textContent =
            stats.total + ' anggota · ' + stats.presentCount + ' hadir · ' + stats.readyCount + ' siap main' +
            (stats.restingCount > 0 ? (' · ' + stats.restingCount + ' istirahat') : '');

        const list = $('attendance-list');
        if (state.members.length === 0) {
            list.innerHTML = '<div class="empty-state">Belum ada anggota terdaftar. Tambah anggota baru di atas untuk mulai!</div>';
            return;
        }

        list.innerHTML = state.members.map(function (m) {
            const att = state.attendance[m.id] || { present: 0, resting: 0 };
            const isPresent = att.present === 1;
            const isResting = isPresent && att.resting === 1;
            const isEditing = state.editingMemberId === m.id;

            const rowCls = 'member-row' + (isResting ? ' is-resting' : (isPresent ? ' is-present' : ''));

            if (isEditing) {
                const errHtml = state.editingError
                    ? '<div class="alert alert-danger member-edit-error">' + escapeHtml(state.editingError) + '</div>'
                    : '';
                return '<div class="' + rowCls + '" data-editing-id="' + escapeHtml(m.id) + '">' +
                    '<div class="member-edit-wrap">' +
                        '<div class="member-edit-row">' +
                            '<input type="text" class="member-edit-input" id="input-edit-member" value="' + escapeHtml(state.editingDraftName) + '" maxlength="' + UI_CFG.MEMBER_NAME_MAX_LEN + '" autocomplete="off" aria-label="Edit nama anggota">' +
                            '<button type="button" class="btn btn-sm btn-primary" data-action="' + UI_CFG.ACTION_SAVE_EDIT + '" data-id="' + escapeHtml(m.id) + '">' + UI_CFG.LABEL_BTN_SAVE + '</button>' +
                            '<button type="button" class="btn btn-sm btn-outline" data-action="' + UI_CFG.ACTION_CANCEL_EDIT + '" data-id="' + escapeHtml(m.id) + '">' + UI_CFG.LABEL_BTN_CANCEL + '</button>' +
                        '</div>' +
                        errHtml +
                    '</div>' +
                '</div>';
            }

            const statusText = !isPresent ? 'Tidak hadir hari ini' : (isResting ? 'Hadir · Sedang Istirahat' : 'Hadir · Siap Main');

            // U-05: Tombol hanya menampilkan aksi (status sudah ditampilkan di baris meta)
            const restBtn = isPresent
                ? '<button type="button" class="btn btn-sm ' + (isResting ? 'btn-rest-off' : 'btn-rest-on') +
                    '" data-action="rest" data-id="' + escapeHtml(m.id) + '">' +
                    (isResting ? UI_CFG.LABEL_BTN_READY : UI_CFG.LABEL_BTN_REST) +
                    '</button>'
                : '';

            const editAria = escapeHtml(UI_CFG.ARIA_EDIT_PREFIX + m.name);
            const deleteAria = escapeHtml(UI_CFG.ARIA_DELETE_PREFIX + m.name);

            return '<div class="' + rowCls + '">' +
                '<div class="member-header">' +
                    '<div class="member-info">' +
                        '<div class="member-name">' + escapeHtml(m.name) + '</div>' +
                        '<div class="member-meta">' + statusText + '</div>' +
                    '</div>' +
                    '<div class="member-icon-actions">' +
                        '<button type="button" class="btn-icon" data-action="' + UI_CFG.ACTION_EDIT + '" data-id="' + escapeHtml(m.id) + '" aria-label="' + editAria + '">' + UI_CFG.LABEL_BTN_EDIT + '</button>' +
                        '<button type="button" class="btn-icon btn-icon-danger" data-action="' + UI_CFG.ACTION_DELETE + '" data-id="' + escapeHtml(m.id) + '" aria-label="' + deleteAria + '">' + UI_CFG.LABEL_BTN_DELETE + '</button>' +
                    '</div>' +
                '</div>' +
                '<div class="member-actions">' +
                    '<button type="button" class="btn btn-sm ' + (isPresent ? 'btn-present-on' : 'btn-present-off') +
                    '" data-action="present" data-id="' + escapeHtml(m.id) + '">' +
                    (isPresent ? '✓ Hadir' : '+ Tandai Hadir') +
                    '</button>' +
                    restBtn +
                '</div>' +
            '</div>';
        }).join('');

        const editInput = $('input-edit-member');
        if (editInput) {
            editInput.addEventListener('input', function () {
                state.editingDraftName = editInput.value;
            });
            editInput.addEventListener('keydown', function (evt) {
                if (evt.key === UI_CFG.KEY_ENTER) {
                    evt.preventDefault();
                    handleSaveEditMember(state.editingMemberId);
                } else if (evt.key === UI_CFG.KEY_ESCAPE) {
                    evt.preventDefault();
                    state.editingMemberId = null;
                    state.editingDraftName = '';
                    state.editingError = '';
                    renderAttendance();
                }
            });
            editInput.focus();
            editInput.setSelectionRange(editInput.value.length, editInput.value.length);
        }

        list.querySelectorAll('button[data-action]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const memberId = btn.getAttribute('data-id');
                const action = btn.getAttribute('data-action');
                const att = state.attendance[memberId] || { present: 0, resting: 0 };
                if (action === 'present') {
                    const nextPresent = att.present === 1 ? 0 : 1;
                    handleToggleAttendance(memberId, nextPresent, 0);
                } else if (action === 'rest') {
                    const nextRest = att.resting === 1 ? 0 : 1;
                    handleToggleAttendance(memberId, 1, nextRest);
                } else if (action === UI_CFG.ACTION_EDIT) {
                    const memberObj = state.members.find(function (x) { return x.id === memberId; });
                    if (!memberObj) return;
                    state.editingMemberId = memberId;
                    state.editingDraftName = memberObj.name;
                    state.editingError = '';
                    renderAttendance();
                } else if (action === UI_CFG.ACTION_CANCEL_EDIT) {
                    state.editingMemberId = null;
                    state.editingDraftName = '';
                    state.editingError = '';
                    renderAttendance();
                } else if (action === UI_CFG.ACTION_SAVE_EDIT) {
                    handleSaveEditMember(memberId);
                } else if (action === UI_CFG.ACTION_DELETE) {
                    const memberObj = state.members.find(function (x) { return x.id === memberId; });
                    if (memberObj) {
                        handleDeleteMember(memberObj);
                    }
                }
            });
        });
    }

    function renderLeaderboard() {
        const pairsEl = $('pair-leaderboard-list');
        const pairs = (state.leaderboard && state.leaderboard.pairs) ? state.leaderboard.pairs : [];

        if (pairs.length === 0) {
            pairsEl.innerHTML = '<div class="empty-state">Belum ada match yang tercatat. Poin pasangan (1 set menang = 1 poin) akan muncul di sini setelah match pertama disimpan.</div>';
        } else {
            pairsEl.innerHTML = pairs.map(function (p, idx) {
                const rank = idx + 1;
                const rankCls = rank <= 3 ? (' rank-' + rank) : '';
                return '<div class="pair-row' + rankCls + '">' +
                    '<div class="pair-rank">#' + rank + '</div>' +
                    '<div class="pair-info">' +
                        '<div class="pair-name">' + escapeHtml(p.pair_name) + '</div>' +
                        '<div class="pair-meta">' +
                            p.matches_played + ' match bareng · ' +
                            p.sets_won + ' set menang dari ' + p.sets_played + ' set' +
                        '</div>' +
                    '</div>' +
                    '<div class="pair-points">' +
                        '<div class="pair-points-val">' + p.points + '</div>' +
                        '<div class="pair-points-lbl">poin</div>' +
                    '</div>' +
                '</div>';
            }).join('');
        }

        const indEl = $('individual-stats-list');
        const inds = (state.leaderboard && state.leaderboard.individuals) ? state.leaderboard.individuals : [];

        if (inds.length === 0) {
            indEl.innerHTML = '<div class="empty-state">Belum ada anggota terdaftar.</div>';
        } else {
            indEl.innerHTML = inds.map(function (m) {
                return '<div class="individual-row">' +
                    '<div class="ind-name">' + escapeHtml(m.name) + '</div>' +
                    '<div class="ind-badges">' +
                        '<span class="stat-chip stat-chip-sets">' + m.sets_won + ' set menang</span>' +
                        '<span class="stat-chip stat-chip-days">' + m.attendance_days + ' hari hadir</span>' +
                    '</div>' +
                '</div>';
            }).join('');
        }
    }

    function renderHistory() {
        const select = $('history-date-filter');
        const availableDates = state.history.dates.slice();
        if (state.today && availableDates.indexOf(state.today) === -1) {
            availableDates.unshift(state.today);
        }

        const currentVal = state.history.filterDate;
        let optsHtml = '<option value="">Semua Hari (Akumulasi)</option>';
        availableDates.forEach(function (d) {
            const label = (d === state.today)
                ? ('Hari Ini (' + formatDateId(d) + ')')
                : formatDateId(d);
            optsHtml += '<option value="' + escapeHtml(d) + '"' + (d === currentVal ? ' selected' : '') + '>' + escapeHtml(label) + '</option>';
        });
        select.innerHTML = optsHtml;

        const matches = state.history.matches || [];
        $('history-summary').textContent = currentVal
            ? (formatDateId(currentVal) + ' · ' + matches.length + ' match')
            : ('Semua hari · ' + matches.length + ' match');

        const listEl = $('history-list');
        if (matches.length === 0) {
            listEl.innerHTML = '<div class="empty-state">Belum ada riwayat match pada filter tanggal ini.</div>';
            return;
        }

        listEl.innerHTML = matches.map(function (m) {
            const teamAName = escapeHtml(m.team_a_1_name + ' & ' + m.team_a_2_name);
            const teamBName = escapeHtml(m.team_b_1_name + ' & ' + m.team_b_2_name);
            const setBadge = Number(m.set_count) === 1
                ? '<span class="pill pill-amber">1 Set (Pengecualian)</span>'
                : '<span class="pill pill-slate">2 Set</span>';
            const resultBadge = m.is_draw
                ? '<span class="pill pill-amber">Seri 1-1</span>'
                : '<span class="pill pill-emerald">' + escapeHtml(m.result_label) + '</span>';

            const s1Winner = Number(m.set1_a) > Number(m.set1_b) ? 'Tim A' : 'Tim B';
            let setsHtml = '<div class="history-set-line">' +
                '<span>Set 1: <strong>' + m.set1_a + ' - ' + m.set1_b + '</strong></span>' +
                '<span>Pemenang: <strong>' + s1Winner + '</strong> (+1 poin)</span>' +
            '</div>';

            if (Number(m.set_count) === 2 && m.set2_a !== null && m.set2_b !== null) {
                const s2Winner = Number(m.set2_a) > Number(m.set2_b) ? 'Tim A' : 'Tim B';
                setsHtml += '<div class="history-set-line">' +
                    '<span>Set 2: <strong>' + m.set2_a + ' - ' + m.set2_b + '</strong></span>' +
                    '<span>Pemenang: <strong>' + s2Winner + '</strong> (+1 poin)</span>' +
                '</div>';
            }

            return '<div class="history-card">' +
                '<div class="history-top">' +
                    '<span class="history-date">' + escapeHtml(formatDateId(m.date)) + '</span>' +
                    '<div class="inline-actions">' + setBadge + resultBadge + '</div>' +
                '</div>' +
                '<div class="history-teams">' +
                    '<span>Tim A: ' + teamAName + '</span>' +
                    '<span>vs</span>' +
                    '<span>Tim B: ' + teamBName + '</span>' +
                '</div>' +
                '<div class="history-sets">' + setsHtml + '</div>' +
            '</div>';
        }).join('');
    }

    // --- Actions ---
    async function handleAddMember(evt) {
        evt.preventDefault();
        const input = $('input-member-name');
        const errEl = $('add-member-error');
        errEl.classList.add('hidden');

        const name = (input.value || '').trim();
        if (!name) {
            errEl.textContent = 'Nama anggota wajib diisi.';
            errEl.classList.remove('hidden');
            return;
        }

        try {
            await Api.addMember(name);
            input.value = '';
            showToast('Anggota "' + name + '" ditambahkan.');
            await refreshAll(false);
        } catch (err) {
            errEl.textContent = err.message;
            errEl.classList.remove('hidden');
        }
    }

    async function handleSaveEditMember(memberId) {
        if (!memberId) return;
        const input = $('input-edit-member');
        const nextName = (input ? input.value : state.editingDraftName || '').trim();
        if (!nextName) {
            state.editingError = UI_CFG.ERR_NAME_REQUIRED;
            renderAttendance();
            return;
        }
        try {
            const url = UI_CFG.MEMBER_API_BASE + encodeURIComponent(memberId);
            const res = await memberApiRequest(url, UI_CFG.HTTP_METHOD_PUT, { name: nextName });
            const savedName = (res && res.member && res.member.name) ? res.member.name : nextName;
            state.editingMemberId = null;
            state.editingDraftName = '';
            state.editingError = '';
            showToast(UI_CFG.TOAST_RENAMED_PREFIX + savedName + UI_CFG.TOAST_RENAMED_SUFFIX);
            await refreshAll(false);
        } catch (err) {
            state.editingError = err.message || UI_CFG.ERR_RENAME_FAILED;
            renderAttendance();
        }
    }

    async function handleDeleteMember(memberObj) {
        const msg = UI_CFG.CONFIRM_DELETE_PREFIX + memberObj.name + UI_CFG.CONFIRM_DELETE_SUFFIX;
        if (!window.confirm(msg)) {
            return;
        }
        try {
            const url = UI_CFG.MEMBER_API_BASE + encodeURIComponent(memberObj.id);
            await memberApiRequest(url, UI_CFG.HTTP_METHOD_DELETE);
            if (state.editingMemberId === memberObj.id) {
                state.editingMemberId = null;
                state.editingDraftName = '';
                state.editingError = '';
            }
            showToast(UI_CFG.TOAST_DELETED_PREFIX + memberObj.name + UI_CFG.TOAST_DELETED_SUFFIX);
            await refreshAll(false);
        } catch (err) {
            showToast(err.message || UI_CFG.ERR_DELETE_FAILED, true);
        }
    }

    async function handleToggleAttendance(memberId, present, resting) {
        try {
            // Optimistic local update for snappy mobile feel
            state.attendance[memberId] = { present: present, resting: resting };
            renderHeader();
            renderAttendance();
            renderDrawAndMatch();

            await Api.setAttendance(memberId, state.today, present, resting);
            await refreshAll(false);
        } catch (err) {
            showToast(err.message || 'Gagal memperbarui kehadiran', true);
            await refreshAll(false);
        }
    }

    async function handleDrawTeam(isRedraw) {
        // U-02: Minta konfirmasi bila Undi Ulang dipicu saat skor sudah dimasukkan
        if (isRedraw === true && state.liveMatch) {
            const lm = state.liveMatch;
            const threshold = UI_CFG.MIN_SCORE_FOR_REDRAW_CONFIRM;
            const hasScore =
                Number(lm.set1_a || 0) > threshold ||
                Number(lm.set1_b || 0) > threshold ||
                Number(lm.set2_a || 0) > threshold ||
                Number(lm.set2_b || 0) > threshold;
            if (hasScore && !window.confirm(UI_CFG.CONFIRM_REDRAW_WITH_SCORE)) {
                return;
            }
        }

        const errBox = $('draw-error-box');
        errBox.classList.add('hidden');
        try {
            const res = await Api.drawTeam(state.today);
            state.liveMatch = res.live_match;
            state.lastSavedSummary = null;
            state.scoreMode = 'live';
            clearFinalFormInputs();
            renderAll();
            showToast('Tim 2v2 berhasil diundi!');
        } catch (err) {
            errBox.textContent = err.message;
            errBox.classList.remove('hidden');
            showToast(err.message, true);
        }
    }

    async function handleManualMatch() {
        const errBox = $('draw-error-box');
        errBox.classList.add('hidden');
        try {
            const res = await Api.startManualMatch(
                state.today,
                [state.manualSelection[0], state.manualSelection[1]],
                [state.manualSelection[2], state.manualSelection[3]]
            );
            state.liveMatch = res.live_match;
            state.lastSavedSummary = null;
            state.scoreMode = 'live';
            state.manualSelection = ['', '', '', ''];
            lastManualPanelSignature = '';
            clearFinalFormInputs();
            renderAll();
            showToast(UI_CFG.TOAST_MANUAL_STARTED);
        } catch (err) {
            errBox.textContent = err.message;
            errBox.classList.remove('hidden');
            showToast(err.message, true);
        }
    }

    async function handleCancelMatch() {
        if (!state.liveMatch) return;
        // U-01: Konfirmasi sebelum membatalkan match agar skor tidak hilang tanpa sengaja
        if (!window.confirm(UI_CFG.CONFIRM_CANCEL_MATCH)) {
            return;
        }
        state.liveMatch = null;
        clearFinalFormInputs();
        renderDrawAndMatch();
        try {
            await Api.saveLiveMatch(null);
            showToast('Draft match dibatalkan.');
        } catch (err) {
            showToast(err.message, true);
        }
    }

    function handleLivePoint(team, delta) {
        if (!state.liveMatch) return;
        const lm = state.liveMatch;
        const curSet = Number(lm.current_set) === 2 ? 2 : 1;
        const keyA = curSet === 1 ? 'set1_a' : 'set2_a';
        const keyB = curSet === 1 ? 'set1_b' : 'set2_b';

        const curA = Number(lm[keyA] || 0);
        const curB = Number(lm[keyB] || 0);

        // Set selesai tidak bisa diubah skor live-nya lagi (F3)
        if (Scoring.isSetFinished(curA, curB)) {
            return;
        }

        if (team === 'A') {
            lm[keyA] = Math.max(0, curA + delta);
        } else {
            lm[keyB] = Math.max(0, curB + delta);
        }

        renderDrawAndMatch();
        scheduleLiveSync();
    }

    function clearFinalFormInputs() {
        $('chk-one-set').checked = false;
        $('group-set2').classList.remove('hidden');
        $('input-set1-a').value = '';
        $('input-set1-b').value = '';
        $('input-set2-a').value = '';
        $('input-set2-b').value = '';
        $('hint-set1').textContent = '';
        $('hint-set2').textContent = '';
        $('final-form-error').classList.add('hidden');
        $('final-form-preview').classList.add('hidden');
    }

    function parseScoreInput(el) {
        const raw = (el.value || '').trim();
        if (raw === '' || !/^\d+$/.test(raw)) return null;
        return parseInt(raw, 10);
    }

    function validateFinalFormInputs() {
        const isOneSet = $('chk-one-set').checked;
        $('group-set2').classList.toggle('hidden', isOneSet);

        const s1a = parseScoreInput($('input-set1-a'));
        const s1b = parseScoreInput($('input-set1-b'));
        const hint1 = $('hint-set1');
        const hint2 = $('hint-set2');
        const preview = $('final-form-preview');

        hint1.textContent = '';
        hint1.className = 'field-hint';
        hint2.textContent = '';
        hint2.className = 'field-hint';
        preview.classList.add('hidden');

        let s1Ok = false;
        if (s1a !== null && s1b !== null) {
            const v1 = Scoring.validateSetScore(s1a, s1b);
            if (v1.valid) {
                s1Ok = true;
                hint1.className = 'field-hint ok';
                hint1.textContent = '✓ Set 1 sah — Tim ' + v1.winner + ' menang' + (v1.deuce ? ' (deuce)' : '');
            } else {
                hint1.className = 'field-hint err';
                hint1.textContent = v1.error;
            }
        }

        if (isOneSet) {
            if (s1Ok) {
                const sum = Scoring.summarizeMatch(1, s1a, s1b, null, null);
                preview.textContent = sum.label;
                preview.classList.remove('hidden');
            }
            return;
        }

        const s2a = parseScoreInput($('input-set2-a'));
        const s2b = parseScoreInput($('input-set2-b'));
        let s2Ok = false;
        if (s2a !== null && s2b !== null) {
            const v2 = Scoring.validateSetScore(s2a, s2b);
            if (v2.valid) {
                s2Ok = true;
                hint2.className = 'field-hint ok';
                hint2.textContent = '✓ Set 2 sah — Tim ' + v2.winner + ' menang' + (v2.deuce ? ' (deuce)' : '');
            } else {
                hint2.className = 'field-hint err';
                hint2.textContent = v2.error;
            }
        }

        if (s1Ok && s2Ok) {
            const sum = Scoring.summarizeMatch(2, s1a, s1b, s2a, s2b);
            preview.textContent = sum.label;
            preview.classList.remove('hidden');
        }
    }

    async function handleFinalScoreSubmit(evt) {
        evt.preventDefault();
        if (!state.liveMatch) return;

        const errEl = $('final-form-error');
        errEl.classList.add('hidden');

        const isOneSet = $('chk-one-set').checked;
        const s1a = parseScoreInput($('input-set1-a'));
        const s1b = parseScoreInput($('input-set1-b'));
        const s2a = isOneSet ? null : parseScoreInput($('input-set2-a'));
        const s2b = isOneSet ? null : parseScoreInput($('input-set2-b'));

        if (s1a === null || s1b === null) {
            errEl.textContent = 'Skor Set 1 wajib diisi kedua tim.';
            errEl.classList.remove('hidden');
            return;
        }
        if (!isOneSet && (s2a === null || s2b === null)) {
            errEl.textContent = 'Skor Set 2 wajib diisi kedua tim (atau centang "Hanya 1 Set").';
            errEl.classList.remove('hidden');
            return;
        }

        // Kirim ke backend PHP sebagai sumber kebenaran validasi skor
        await submitMatchToBackend({
            date: state.liveMatch.date || state.today,
            team_a_1: state.liveMatch.team_a[0].id,
            team_a_2: state.liveMatch.team_a[1].id,
            team_b_1: state.liveMatch.team_b[0].id,
            team_b_2: state.liveMatch.team_b[1].id,
            set_count: isOneSet ? 1 : 2,
            set1_a: s1a,
            set1_b: s1b,
            set2_a: s2a,
            set2_b: s2b
        }, errEl);
    }

    async function submitMatchToBackend(payload, errorTargetEl) {
        if (state.busy) return;
        state.busy = true;
        try {
            const res = await Api.saveMatch(payload);
            const m = res.match;
            const scoreStr = Number(m.set_count) === 1
                ? ('Set 1: ' + m.set1_a + '-' + m.set1_b + ' (1 Set)')
                : ('Set 1: ' + m.set1_a + '-' + m.set1_b + ', Set 2: ' + m.set2_a + '-' + m.set2_b);

            state.lastSavedSummary = m.team_a_1_name + ' & ' + m.team_a_2_name + ' vs ' +
                m.team_b_1_name + ' & ' + m.team_b_2_name + ' · ' + scoreStr + ' · ' + m.result_label;
            state.liveMatch = null;
            clearFinalFormInputs();
            showToast('Match tersimpan! Leaderboard pasangan diperbarui.');
            await refreshAll(true);
        } catch (err) {
            if (errorTargetEl) {
                errorTargetEl.textContent = err.message;
                errorTargetEl.classList.remove('hidden');
            }
            showToast(err.message, true);
        } finally {
            state.busy = false;
        }
    }

    // --- Event Wiring ---
    function bindEvents() {
        document.querySelectorAll('.nav-item').forEach(function (btn) {
            btn.addEventListener('click', function () {
                switchView(btn.getAttribute('data-view'));
            });
        });

        $('btn-goto-hadir').addEventListener('click', function () {
            switchView('hadir');
        });

        $('form-add-member').addEventListener('submit', handleAddMember);
        $('btn-draw-team').addEventListener('click', function () { handleDrawTeam(false); });
        $('formation-btn-draw').addEventListener('click', function () {
            state.formationMode = UI_CFG.FORMATION_DRAW;
            renderDrawAndMatch();
        });
        $('formation-btn-manual').addEventListener('click', function () {
            state.formationMode = UI_CFG.FORMATION_MANUAL;
            renderDrawAndMatch();
        });
        document.querySelectorAll('.manual-player-select').forEach(function (select) {
            select.addEventListener('change', function () {
                const slot = Number(select.getAttribute('data-manual-slot'));
                state.manualSelection[slot] = select.value;
                lastManualPanelSignature = '';
                renderFormationPanel(getAttendanceStats());
            });
        });
        $('btn-start-manual').addEventListener('click', handleManualMatch);
        $('btn-redraw-team').addEventListener('click', function () { handleDrawTeam(true); });
        $('btn-cancel-match').addEventListener('click', handleCancelMatch);

        $('mode-btn-live').addEventListener('click', function () {
            state.scoreMode = 'live';
            renderDrawAndMatch();
        });
        $('mode-btn-final').addEventListener('click', function () {
            state.scoreMode = 'final';
            renderDrawAndMatch();
        });

        $('btn-live-plus-a').addEventListener('click', function () { handleLivePoint('A', 1); });
        $('btn-live-minus-a').addEventListener('click', function () { handleLivePoint('A', -1); });
        $('btn-live-plus-b').addEventListener('click', function () { handleLivePoint('B', 1); });
        $('btn-live-minus-b').addEventListener('click', function () { handleLivePoint('B', -1); });

        $('chk-one-set').addEventListener('change', validateFinalFormInputs);
        ['input-set1-a', 'input-set1-b', 'input-set2-a', 'input-set2-b'].forEach(function (id) {
            $(id).addEventListener('input', validateFinalFormInputs);
        });
        $('form-final-score').addEventListener('submit', handleFinalScoreSubmit);

        $('history-date-filter').addEventListener('change', async function (evt) {
            state.history.filterDate = evt.target.value;
            try {
                const res = await Api.getMatches(state.history.filterDate);
                state.history.matches = res.matches || [];
                renderHistory();
            } catch (err) {
                showToast(err.message, true);
            }
        });

        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'visible') {
                refreshAll(false);
                if (sseStream) sseStream.restart();
            }
        });
    }

    // --- Boot ---
    async function init() {
        bindEvents();
        await refreshAll(false);

        sseStream = Api.createEventStream(
            function () { return state.eventVersion; },
            {
                onStatus: renderSseStatus,
                onConnected: function (payload) {
                    if (payload && Number(payload.version) > state.eventVersion) {
                        refreshAll(true);
                    }
                },
                onUpdate: function (payload) {
                    const incomingVersion = payload ? Number(payload.version || 0) : 0;
                    if (incomingVersion === 0 || incomingVersion > state.eventVersion) {
                        refreshAll(true);
                    }
                }
            }
        );
    }

    init();
})();
