/**
 * Validasi skor di sisi klien (pendamping UX saja).
 * Sumber kebenaran validasi skor tetap di backend PHP (api/lib/scoring.php).
 */
window.PBDRCScoring = (function () {
    'use strict';

    function validateSetScore(a, b) {
        if (!Number.isInteger(a) || !Number.isInteger(b) || a < 0 || b < 0) {
            return {
                valid: false,
                error: 'Skor tidak valid: skor harus berupa angka bulat tidak negatif'
            };
        }

        if (a === b) {
            return {
                valid: false,
                error: 'Skor tidak valid: skor set tidak boleh seri'
            };
        }

        const winner = Math.max(a, b);
        const loser = Math.min(a, b);
        const diff = winner - loser;

        if (winner < 21) {
            return {
                valid: false,
                error: 'Skor tidak valid: pemenang set harus mencapai minimal 21 poin'
            };
        }

        if (diff < 2) {
            return {
                valid: false,
                error: 'Skor tidak valid: pemenang set harus unggul minimal 2 poin'
            };
        }

        if (loser < 20 && winner !== 21) {
            return {
                valid: false,
                error: 'Skor tidak valid: tanpa deuce (20-20), set berakhir tepat di poin 21'
            };
        }

        if (loser >= 20 && diff !== 2) {
            return {
                valid: false,
                error: 'Skor tidak valid: pada deuce (20-20 ke atas), set berakhir saat selisih tepat 2 poin'
            };
        }

        return {
            valid: true,
            winner: a > b ? 'A' : 'B',
            deuce: loser >= 20
        };
    }

    function isDeuceActive(a, b) {
        return a >= 20 && b >= 20 && Math.abs(a - b) < 2;
    }

    function isSetFinished(a, b) {
        return validateSetScore(a, b).valid;
    }

    function summarizeMatch(setCount, set1A, set1B, set2A, set2B) {
        const s1 = validateSetScore(set1A, set1B);
        if (!s1.valid) {
            return { valid: false, error: 'Set 1: ' + s1.error };
        }

        if (setCount === 1) {
            return {
                valid: true,
                setCount: 1,
                winsA: s1.winner === 'A' ? 1 : 0,
                winsB: s1.winner === 'B' ? 1 : 0,
                isDraw: false,
                label: s1.winner === 'A'
                    ? 'Tim A Menang 1-0 (1 Set · Tim A +1 poin)'
                    : 'Tim B Menang 0-1 (1 Set · Tim B +1 poin)'
            };
        }

        const s2 = validateSetScore(set2A, set2B);
        if (!s2.valid) {
            return { valid: false, error: 'Set 2: ' + s2.error };
        }

        const winsA = (s1.winner === 'A' ? 1 : 0) + (s2.winner === 'A' ? 1 : 0);
        const winsB = (s1.winner === 'B' ? 1 : 0) + (s2.winner === 'B' ? 1 : 0);

        if (winsA === 1 && winsB === 1) {
            return {
                valid: true,
                setCount: 2,
                winsA: 1,
                winsB: 1,
                isDraw: true,
                label: 'Seri 1-1 · Masing-masing pasangan +1 poin'
            };
        }

        return {
            valid: true,
            setCount: 2,
            winsA: winsA,
            winsB: winsB,
            isDraw: false,
            label: winsA === 2
                ? 'Tim A Menang 2-0 · Pasangan Tim A +2 poin'
                : 'Tim B Menang 0-2 · Pasangan Tim B +2 poin'
        };
    }

    return {
        validateSetScore: validateSetScore,
        isDeuceActive: isDeuceActive,
        isSetFinished: isSetFinished,
        summarizeMatch: summarizeMatch
    };
})();
