"""SQLite connection and schema initialization for the Comunicados app."""

from contextlib import contextmanager
from pathlib import Path
import sqlite3
from typing import Iterator

BASE_DIR = Path(__file__).resolve().parent.parent
DB_PATH = BASE_DIR / "comunicados.db"
STATIC_DIR = BASE_DIR / "static"
ASSETS_DIR = STATIC_DIR / "assets"
UPLOADS_DIR = BASE_DIR / "uploads"


def get_connection() -> sqlite3.Connection:
    """Open a SQLite connection configured with dict-like Row access and WAL mode."""
    conn = sqlite3.connect(DB_PATH, check_same_thread=False)
    conn.row_factory = sqlite3.Row
    conn.execute("PRAGMA journal_mode=WAL;")
    conn.execute("PRAGMA foreign_keys=ON;")
    return conn


@contextmanager
def db_session() -> Iterator[sqlite3.Connection]:
    """Provide a transactional SQLite connection context manager."""
    conn = get_connection()
    try:
        yield conn
        conn.commit()
    except Exception:
        conn.rollback()
        raise
    finally:
        conn.close()


def init_db() -> None:
    """Create database tables and upload directories if they do not exist."""
    UPLOADS_DIR.mkdir(parents=True, exist_ok=True)
    ASSETS_DIR.mkdir(parents=True, exist_ok=True)

    with db_session() as conn:
        conn.execute(
            """
            CREATE TABLE IF NOT EXISTS modules (
                id TEXT PRIMARY KEY,
                mes TEXT NOT NULL,
                carrera TEXT NOT NULL,
                nivel TEXT NOT NULL,
                modulo TEXT NOT NULL DEFAULT '',
                asignatura TEXT NOT NULL,
                docente TEXT NOT NULL,
                inicio_lunes_iso TEXT NOT NULL,
                fin_texto TEXT NOT NULL DEFAULT '',
                clases_json TEXT NOT NULL DEFAULT '[]',
                cronograma_eventos_json TEXT NOT NULL DEFAULT '[]',
                horario TEXT NOT NULL DEFAULT '20:00 a 22:00 horas',
                habilitado INTEGER NOT NULL DEFAULT 1,
                sort_order INTEGER NOT NULL DEFAULT 0,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
            """
        )

        conn.execute(
            """
            CREATE TABLE IF NOT EXISTS app_settings (
                id INTEGER PRIMARY KEY CHECK (id = 1),
                custom_logo_url TEXT,
                logo_size_px INTEGER NOT NULL DEFAULT 56,
                custom_character_url TEXT,
                character_visible INTEGER NOT NULL DEFAULT 1,
                character_generic_json TEXT NOT NULL DEFAULT '{"scale":100,"x":0,"y":0}',
                character_individual_json TEXT NOT NULL DEFAULT '{"scale":105,"x":0,"y":0}',
                schedule_visible INTEGER NOT NULL DEFAULT 1,
                config_json TEXT NOT NULL DEFAULT '{}',
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
            """
        )
