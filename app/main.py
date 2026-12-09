"""FastAPI application for the Generador de Comunicados Académicos."""

import json
from contextlib import asynccontextmanager
from pathlib import Path
from typing import Any, Dict, List
from uuid import uuid4

from fastapi import FastAPI, HTTPException
from fastapi.middleware.cors import CORSMiddleware
from fastapi.responses import FileResponse
from fastapi.staticfiles import StaticFiles

from .database import ASSETS_DIR, STATIC_DIR, db_session, init_db
from .models import (
    DEFAULT_CONFIG,
    AppStatePayload,
    BulkImportPayload,
    ModulePayload,
    SettingsPayload,
    row_to_module,
    row_to_settings,
    sanitize_subtitle,
)
from .seed import load_seed_modules

BASE_DIR = Path(__file__).resolve().parent.parent
INDEX_HTML = BASE_DIR / "generador_de_comunicados_universitario_jap_n.html"


def _default_settings_state() -> Dict[str, Any]:
    """Return the factory settings dictionary (without modules)."""
    return row_to_settings(
        {
            "custom_logo_url": None,
            "logo_size_px": 56,
            "custom_character_url": None,
            "character_visible": 1,
            "character_generic_json": '{"scale":100,"x":0,"y":0}',
            "character_individual_json": '{"scale":105,"x":0,"y":0}',
            "schedule_visible": 1,
            "config_json": json.dumps(DEFAULT_CONFIG),
        }
    )


def _insert_modules(conn, modules: List[ModulePayload]) -> None:
    """Insert modules preserving their payload order, avoiding duplicate ids."""
    seen: set[str] = set()
    for order, mod in enumerate(modules):
        module_id = (mod.id or "").strip() or f"mod-{uuid4().hex[:12]}"
        while module_id in seen:
            module_id = f"mod-{uuid4().hex[:12]}"
        seen.add(module_id)

        conn.execute(
            """
            INSERT INTO modules (
                id, mes, carrera, nivel, modulo, asignatura, docente,
                inicio_lunes_iso, fin_texto, clases_json, cronograma_eventos_json,
                horario, habilitado, sort_order, updated_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
            """,
            (
                module_id,
                mod.mes,
                mod.carrera,
                mod.nivel,
                mod.modulo or "",
                mod.asignatura,
                mod.docente,
                mod.inicioLunesISO,
                mod.finTexto or "",
                json.dumps(mod.clases, ensure_ascii=False),
                json.dumps(mod.cronogramaEventos, ensure_ascii=False),
                mod.horario or "20:00 a 22:00 horas",
                1 if mod.habilitado else 0,
                order,
            ),
        )


def _replace_modules(conn, modules: List[ModulePayload]) -> None:
    conn.execute("DELETE FROM modules")
    _insert_modules(conn, modules)


def _save_settings(conn, settings: Any) -> None:
    """Upsert the single app_settings row from a payload-like object."""
    config = dict(DEFAULT_CONFIG)
    config.update(getattr(settings, "config", None) or {})
    config["subtitle"] = sanitize_subtitle(config.get("subtitle"))

    generic = getattr(settings, "characterGeneric", None)
    individual = getattr(settings, "characterIndividual", None)

    conn.execute(
        """
        INSERT INTO app_settings (
            id, custom_logo_url, logo_size_px, custom_character_url,
            character_visible, character_generic_json, character_individual_json,
            schedule_visible, config_json, updated_at
        ) VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
        ON CONFLICT(id) DO UPDATE SET
            custom_logo_url = excluded.custom_logo_url,
            logo_size_px = excluded.logo_size_px,
            custom_character_url = excluded.custom_character_url,
            character_visible = excluded.character_visible,
            character_generic_json = excluded.character_generic_json,
            character_individual_json = excluded.character_individual_json,
            schedule_visible = excluded.schedule_visible,
            config_json = excluded.config_json,
            updated_at = CURRENT_TIMESTAMP
        """,
        (
            getattr(settings, "customLogoDataUrl", None),
            int(getattr(settings, "logoSizePx", 56) or 56),
            getattr(settings, "customCharacterDataUrl", None),
            1 if getattr(settings, "characterVisible", True) else 0,
            json.dumps(generic.model_dump() if generic else {"scale": 100, "x": 0, "y": 0}),
            json.dumps(individual.model_dump() if individual else {"scale": 105, "x": 0, "y": 0}),
            1 if getattr(settings, "scheduleVisible", True) else 0,
            json.dumps(config, ensure_ascii=False),
        ),
    )


def _read_state() -> Dict[str, Any]:
    with db_session() as conn:
        module_rows = conn.execute(
            "SELECT * FROM modules ORDER BY sort_order, rowid"
        ).fetchall()
        settings_row = conn.execute(
            "SELECT * FROM app_settings WHERE id = 1"
        ).fetchone()

    modules = [row_to_module(row) for row in module_rows]
    settings = row_to_settings(settings_row) if settings_row else _default_settings_state()
    return {"modules": modules, **settings}


def _seed_if_empty() -> None:
    """Populate the database with the factory catalog and defaults on first run."""
    with db_session() as conn:
        count = conn.execute("SELECT COUNT(*) AS total FROM modules").fetchone()["total"]
        if count == 0:
            seed = [ModulePayload(**item) for item in load_seed_modules()]
            _insert_modules(conn, seed)

        exists = conn.execute(
            "SELECT 1 FROM app_settings WHERE id = 1"
        ).fetchone()
        if not exists:
            _save_settings(conn, SettingsPayload())


@asynccontextmanager
async def lifespan(app: FastAPI):
    init_db()
    _seed_if_empty()
    yield


app = FastAPI(
    title="Generador de Comunicados Académicos - ITS Japón",
    version="1.0.0",
    lifespan=lifespan,
)

app.add_middleware(
    CORSMiddleware,
    allow_origins=["*"],
    allow_credentials=True,
    allow_methods=["*"],
    allow_headers=["*"],
)


@app.get("/api/health")
def health() -> Dict[str, str]:
    return {"status": "ok"}


@app.get("/api/state")
def get_state() -> Dict[str, Any]:
    """Return the complete application state consumed by the frontend."""
    return _read_state()


@app.put("/api/state")
def put_state(payload: AppStatePayload) -> Dict[str, Any]:
    """Replace the complete application state (modules + settings)."""
    with db_session() as conn:
        _replace_modules(conn, payload.modules)
        _save_settings(conn, payload)
    return _read_state()


@app.post("/api/reset")
def reset_state() -> Dict[str, Any]:
    """Restore the factory catalog (46 modules) and default visual settings."""
    with db_session() as conn:
        _replace_modules(
            conn, [ModulePayload(**item) for item in load_seed_modules()]
        )
        _save_settings(conn, SettingsPayload())
    return _read_state()


@app.get("/api/modules")
def list_modules() -> List[Dict[str, Any]]:
    return _read_state()["modules"]


@app.post("/api/modules", status_code=201)
def create_module(payload: ModulePayload) -> Dict[str, Any]:
    with db_session() as conn:
        max_order = conn.execute(
            "SELECT COALESCE(MAX(sort_order), -1) AS value FROM modules"
        ).fetchone()["value"]
        module_id = (payload.id or "").strip() or f"mod-{uuid4().hex[:12]}"
        payload = payload.model_copy(
            update={"id": module_id, "horario": payload.horario or "20:00 a 22:00 horas"}
        )
        _insert_modules(conn, [payload])
        conn.execute(
            "UPDATE modules SET sort_order = ? WHERE id = ?",
            (max_order + 1, module_id),
        )
        row = conn.execute("SELECT * FROM modules WHERE id = ?", (module_id,)).fetchone()
    return row_to_module(row)


@app.put("/api/modules/{module_id}")
def update_module(module_id: str, payload: ModulePayload) -> Dict[str, Any]:
    with db_session() as conn:
        exists = conn.execute(
            "SELECT 1 FROM modules WHERE id = ?", (module_id,)
        ).fetchone()
        if not exists:
            raise HTTPException(status_code=404, detail="Módulo no encontrado")

        conn.execute(
            """
            UPDATE modules SET
                mes = ?, carrera = ?, nivel = ?, modulo = ?, asignatura = ?,
                docente = ?, inicio_lunes_iso = ?, fin_texto = ?, clases_json = ?,
                cronograma_eventos_json = ?, horario = ?, habilitado = ?,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
            """,
            (
                payload.mes,
                payload.carrera,
                payload.nivel,
                payload.modulo or "",
                payload.asignatura,
                payload.docente,
                payload.inicioLunesISO,
                payload.finTexto or "",
                json.dumps(payload.clases, ensure_ascii=False),
                json.dumps(payload.cronogramaEventos, ensure_ascii=False),
                payload.horario or "20:00 a 22:00 horas",
                1 if payload.habilitado else 0,
                module_id,
            ),
        )
        row = conn.execute("SELECT * FROM modules WHERE id = ?", (module_id,)).fetchone()
    return row_to_module(row)


@app.delete("/api/modules/{module_id}", status_code=204)
def delete_module(module_id: str) -> None:
    with db_session() as conn:
        cursor = conn.execute("DELETE FROM modules WHERE id = ?", (module_id,))
        if cursor.rowcount == 0:
            raise HTTPException(status_code=404, detail="Módulo no encontrado")


@app.post("/api/modules/bulk")
def bulk_import(payload: BulkImportPayload) -> Dict[str, Any]:
    """Replace all modules from an Excel/JSON import, optionally with settings."""
    with db_session() as conn:
        _replace_modules(conn, payload.modules)
        if payload.settings is not None:
            _save_settings(conn, payload.settings)
    return _read_state()


STATIC_DIR.mkdir(parents=True, exist_ok=True)
ASSETS_DIR.mkdir(parents=True, exist_ok=True)
app.mount("/static", StaticFiles(directory=str(STATIC_DIR)), name="static")


@app.get("/", include_in_schema=False)
def index() -> FileResponse:
    if not INDEX_HTML.exists():
        raise HTTPException(status_code=404, detail="Frontend no encontrado")
    return FileResponse(INDEX_HTML, media_type="text/html")


@app.get("/generador_de_comunicados_universitario_jap_n.html", include_in_schema=False)
def index_alias() -> FileResponse:
    return index()
