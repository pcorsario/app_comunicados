"""Pydantic models and serialization helpers for FastAPI endpoints."""

import json
import sqlite3
from typing import Any, Dict, List, Optional
from pydantic import BaseModel, Field


DEFAULT_SUBTITLE = "MSC. PATRICIO VACA ESCOBAR - COORDINADOR DE CARRERA EN LÍNEA"

DEFAULT_CONFIG: Dict[str, Any] = {
    "activeMonth": "DICIEMBRE",
    "period": "2026_2",
    "month": "DICIEMBRE",
    "title": "RECORDATORIO: INICIO DE MÓDULOS",
    "subtitle": DEFAULT_SUBTITLE,
    "disabledBadge": "Nota: 3er nivel no habilitado",
    "mode": "generic",
    "genericLevelFilter": "ALL",
    "selectedProfessor": "ALL",
    "selectedModuleId": "mod-30",
}


class CharacterTransform(BaseModel):
    scale: int = Field(default=100, ge=30, le=220)
    x: int = Field(default=0, ge=-200, le=200)
    y: int = Field(default=0, ge=-200, le=200)


class ModulePayload(BaseModel):
    id: Optional[str] = None
    mes: str
    carrera: str
    nivel: str
    modulo: str = ""
    asignatura: str
    docente: str
    inicioLunesISO: str
    finTexto: str = ""
    clases: List[str] = Field(default_factory=list)
    cronogramaEventos: List[str] = Field(default_factory=list)
    horario: str = "20:00 a 22:00 horas"
    habilitado: bool = True


class SettingsPayload(BaseModel):
    customLogoDataUrl: Optional[str] = None
    logoSizePx: int = Field(default=56, ge=32, le=150)
    customCharacterDataUrl: Optional[str] = None
    characterVisible: bool = True
    characterGeneric: CharacterTransform = Field(default_factory=lambda: CharacterTransform(scale=100, x=0, y=0))
    characterIndividual: CharacterTransform = Field(default_factory=lambda: CharacterTransform(scale=105, x=0, y=0))
    scheduleVisible: bool = True
    config: Dict[str, Any] = Field(default_factory=lambda: dict(DEFAULT_CONFIG))


class BulkImportPayload(BaseModel):
    modules: List[ModulePayload]
    settings: Optional[SettingsPayload] = None


class AppStatePayload(BaseModel):
    """Full application state exchanged with the frontend."""

    modules: List[ModulePayload] = Field(default_factory=list)
    customLogoDataUrl: Optional[str] = None
    logoSizePx: int = Field(default=56, ge=32, le=150)
    customCharacterDataUrl: Optional[str] = None
    characterVisible: bool = True
    characterGeneric: CharacterTransform = Field(
        default_factory=lambda: CharacterTransform(scale=100, x=0, y=0)
    )
    characterIndividual: CharacterTransform = Field(
        default_factory=lambda: CharacterTransform(scale=105, x=0, y=0)
    )
    scheduleVisible: bool = True
    config: Dict[str, Any] = Field(default_factory=lambda: dict(DEFAULT_CONFIG))


def sanitize_subtitle(sub: Optional[str]) -> str:
    """Remove legacy campus/mascot text if imported from an older backup."""
    if not sub:
        return DEFAULT_SUBTITLE
    lower = sub.lower()
    if "pumas" in lower or "pomasqui" in lower:
        return DEFAULT_SUBTITLE
    return sub


def row_to_module(row: sqlite3.Row) -> Dict[str, Any]:
    """Convert a SQLite modules row into the frontend camelCase dictionary."""
    return {
        "id": row["id"],
        "mes": row["mes"],
        "carrera": row["carrera"],
        "nivel": row["nivel"],
        "modulo": row["modulo"],
        "asignatura": row["asignatura"],
        "docente": row["docente"],
        "inicioLunesISO": row["inicio_lunes_iso"],
        "finTexto": row["fin_texto"],
        "clases": json.loads(row["clases_json"] or "[]"),
        "cronogramaEventos": json.loads(row["cronograma_eventos_json"] or "[]"),
        "horario": row["horario"],
        "habilitado": bool(row["habilitado"]),
    }


def row_to_settings(row: sqlite3.Row) -> Dict[str, Any]:
    """Convert a SQLite app_settings row into the frontend state dictionary."""
    cfg = {**DEFAULT_CONFIG, **json.loads(row["config_json"] or "{}")}
    cfg["subtitle"] = sanitize_subtitle(cfg.get("subtitle"))
    return {
        "customLogoDataUrl": row["custom_logo_url"],
        "logoSizePx": row["logo_size_px"],
        "customCharacterDataUrl": row["custom_character_url"],
        "characterVisible": bool(row["character_visible"]),
        "characterGeneric": json.loads(row["character_generic_json"] or '{"scale":100,"x":0,"y":0}'),
        "characterIndividual": json.loads(row["character_individual_json"] or '{"scale":105,"x":0,"y":0}'),
        "scheduleVisible": bool(row["schedule_visible"]),
        "config": cfg,
    }
