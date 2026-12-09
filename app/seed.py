"""Default catalog seed for the 2026_2 academic period."""

import json
from pathlib import Path
from typing import Any, Dict, List

SEED_PATH = Path(__file__).with_name("seed_modules.json")


def load_seed_modules() -> List[Dict[str, Any]]:
    """Return the factory catalog of the 46 preloaded modules."""
    return json.loads(SEED_PATH.read_text(encoding="utf-8"))
