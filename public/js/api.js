/**
 * Client HTTP API + SSE Realtime untuk PBDRC
 */
window.PBDRCApi = (function () {
    'use strict';

    async function request(url, options) {
        const opts = Object.assign({
            headers: {
                'Accept': 'application/json'
            },
            cache: 'no-store'
        }, options || {});

        if (opts.body && typeof opts.body !== 'string') {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(opts.body);
        }

        const response = await fetch(url, opts);
        let data = null;
        try {
            data = await response.json();
        } catch (e) {
            data = null;
        }

        if (!response.ok) {
            const msg = (data && data.error) ? data.error : ('Permintaan gagal (HTTP ' + response.status + ')');
            const err = new Error(msg);
            err.status = response.status;
            err.data = data;
            throw err;
        }

        return data;
    }

    function getBootstrap(date) {
        const q = date ? ('?date=' + encodeURIComponent(date)) : '';
        return request('/api/bootstrap' + q);
    }

    function addMember(name) {
        return request('/api/members', {
            method: 'POST',
            body: { name: name }
        });
    }

    function setAttendance(memberId, date, present, resting) {
        return request('/api/attendance', {
            method: 'POST',
            body: {
                member_id: memberId,
                date: date,
                present: present ? 1 : 0,
                resting: resting ? 1 : 0
            }
        });
    }

    function drawTeam(date) {
        return request('/api/draw', {
            method: 'POST',
            body: { date: date }
        });
    }

    function startManualMatch(date, teamAIds, teamBIds) {
        return request('/api/manual-match', {
            method: 'POST',
            body: {
                date: date,
                team_a: teamAIds,
                team_b: teamBIds
            }
        });
    }

    function saveLiveMatch(liveMatch) {
        return request('/api/live', {
            method: 'POST',
            body: { live_match: liveMatch }
        });
    }

    function saveMatch(payload) {
        return request('/api/matches', {
            method: 'POST',
            body: payload
        });
    }

    function getMatches(date) {
        const q = date ? ('?date=' + encodeURIComponent(date)) : '';
        return request('/api/matches' + q);
    }

    /**
     * SSE Client dengan auto-reconnect ringan
     */
    function createEventStream(getVersionFn, handlers) {
        let es = null;
        let reconnectTimer = null;
        let stopped = false;

        function setStatus(state) {
            if (handlers && handlers.onStatus) {
                handlers.onStatus(state);
            }
        }

        function connect() {
            if (stopped || typeof EventSource === 'undefined') {
                setStatus('offline');
                return;
            }

            if (es) {
                try { es.close(); } catch (e) { /* ignore */ }
                es = null;
            }

            const since = getVersionFn ? getVersionFn() : 0;
            setStatus('connecting');
            es = new EventSource('/api/events?since=' + encodeURIComponent(String(since)));

            es.onopen = function () {
                setStatus('live');
            };

            es.addEventListener('connected', function (evt) {
                setStatus('live');
                try {
                    const payload = JSON.parse(evt.data);
                    if (handlers && handlers.onConnected) {
                        handlers.onConnected(payload);
                    }
                } catch (e) { /* ignore */ }
            });

            es.addEventListener('update', function (evt) {
                setStatus('live');
                try {
                    const payload = JSON.parse(evt.data);
                    if (handlers && handlers.onUpdate) {
                        handlers.onUpdate(payload);
                    }
                } catch (e) {
                    if (handlers && handlers.onUpdate) {
                        handlers.onUpdate({ version: 0 });
                    }
                }
            });

            es.onerror = function () {
                setStatus('connecting');
                if (es && es.readyState === EventSource.CLOSED && !stopped) {
                    scheduleReconnect();
                }
            };
        }

        function scheduleReconnect() {
            if (reconnectTimer || stopped) return;
            reconnectTimer = setTimeout(function () {
                reconnectTimer = null;
                connect();
            }, 1500);
        }

        function restart() {
            if (reconnectTimer) {
                clearTimeout(reconnectTimer);
                reconnectTimer = null;
            }
            connect();
        }

        function close() {
            stopped = true;
            if (reconnectTimer) {
                clearTimeout(reconnectTimer);
                reconnectTimer = null;
            }
            if (es) {
                try { es.close(); } catch (e) { /* ignore */ }
                es = null;
            }
        }

        connect();

        return {
            restart: restart,
            close: close
        };
    }

    return {
        getBootstrap: getBootstrap,
        addMember: addMember,
        setAttendance: setAttendance,
        drawTeam: drawTeam,
        startManualMatch: startManualMatch,
        saveLiveMatch: saveLiveMatch,
        saveMatch: saveMatch,
        getMatches: getMatches,
        createEventStream: createEventStream
    };
})();
