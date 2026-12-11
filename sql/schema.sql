-- Skema Database SQLite — PBDRC Turnamen Badminton Internal
-- Sesuai PRD v1.5 Final (Seksi 7)

PRAGMA foreign_keys = ON;
PRAGMA journal_mode = WAL;
PRAGMA busy_timeout = 5000;

CREATE TABLE IF NOT EXISTS members (
    id TEXT PRIMARY KEY,
    name TEXT NOT NULL UNIQUE COLLATE NOCASE,
    created_at TEXT NOT NULL,
    active INTEGER NOT NULL DEFAULT 1
);

CREATE TABLE IF NOT EXISTS attendance_days (
    id TEXT PRIMARY KEY,
    member_id TEXT NOT NULL,
    date TEXT NOT NULL,
    present INTEGER NOT NULL DEFAULT 1 CHECK (present IN (0, 1)),
    resting INTEGER NOT NULL DEFAULT 0 CHECK (resting IN (0, 1)),
    UNIQUE(member_id, date),
    FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS idx_attendance_date ON attendance_days(date);
CREATE INDEX IF NOT EXISTS idx_attendance_member ON attendance_days(member_id);

CREATE TABLE IF NOT EXISTS matches (
    id TEXT PRIMARY KEY,
    date TEXT NOT NULL,
    team_a_1 TEXT NOT NULL,
    team_a_2 TEXT NOT NULL,
    team_b_1 TEXT NOT NULL,
    team_b_2 TEXT NOT NULL,
    set_count INTEGER NOT NULL CHECK (set_count IN (1, 2)),
    set1_a INTEGER NOT NULL CHECK (set1_a >= 0),
    set1_b INTEGER NOT NULL CHECK (set1_b >= 0),
    set2_a INTEGER NULL CHECK (set2_a IS NULL OR set2_a >= 0),
    set2_b INTEGER NULL CHECK (set2_b IS NULL OR set2_b >= 0),
    created_at TEXT NOT NULL,
    CHECK (
        team_a_1 != team_a_2 AND
        team_a_1 != team_b_1 AND
        team_a_1 != team_b_2 AND
        team_a_2 != team_b_1 AND
        team_a_2 != team_b_2 AND
        team_b_1 != team_b_2
    ),
    CHECK (
        (set_count = 1 AND set2_a IS NULL AND set2_b IS NULL) OR
        (set_count = 2 AND set2_a IS NOT NULL AND set2_b IS NOT NULL)
    ),
    FOREIGN KEY (team_a_1) REFERENCES members(id) ON DELETE RESTRICT,
    FOREIGN KEY (team_a_2) REFERENCES members(id) ON DELETE RESTRICT,
    FOREIGN KEY (team_b_1) REFERENCES members(id) ON DELETE RESTRICT,
    FOREIGN KEY (team_b_2) REFERENCES members(id) ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS idx_matches_date ON matches(date DESC, created_at DESC);

CREATE TABLE IF NOT EXISTS app_state (
    key TEXT PRIMARY KEY,
    value TEXT NOT NULL,
    updated_at TEXT NOT NULL
);
