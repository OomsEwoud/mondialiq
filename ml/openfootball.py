"""Validate and stage pinned English league snapshots separately from production."""

import argparse
import hashlib
import json
from datetime import datetime, timezone
from itertools import permutations
from pathlib import Path
from tempfile import NamedTemporaryFile

REVISION = "d2e7f3a19cc33c927bc094a6206e6251475cfa20"
SHA256 = "8d09f0f9846981626cdfec48903e1f21e7c79aabe6f92535c9e092e8e79b808b"
SOURCE = (
    f"https://github.com/openfootball/football.json/blob/{REVISION}/2022-23/en.1.json"
)


def validate(data: dict) -> list[dict]:
    if data["name"] != "English Premier League 2022/23":
        raise ValueError("Wrong competition")
    teams, slots, pairs = set(), set(), {}
    for match in data["matches"]:
        home, away = match["team1"], match["team2"]
        if (
            any(
                not isinstance(t, str) or not t.strip() or t != t.strip()
                for t in (home, away)
            )
            or home.casefold() == away.casefold()
        ):
            raise ValueError("Invalid teams")
        date = datetime.strptime(match["date"] + " " + match["time"], "%Y-%m-%d %H:%M")
        if not datetime(2022, 7, 1) <= date < datetime(2023, 7, 1):
            raise ValueError("Wrong season")
        goals = match["score"]["ft"]
        if (
            not isinstance(goals, list)
            or len(goals) != 2
            or any(type(g) is not int or not 0 <= g <= 30 for g in goals)
        ):
            raise ValueError("Invalid score")
        if (home, away) in pairs or any((t, date) in slots for t in (home, away)):
            raise ValueError("Duplicate or conflicting fixture")
        teams.update([home, away])
        slots.update([(home, date), (away, date)])
        pairs[home, away] = {
            "home": home,
            "away": away,
            "local_time": date.isoformat(),
            "ft": goals,
        }
    if len(teams) != 20 or set(pairs) != set(permutations(teams, 2)):
        raise ValueError("Incomplete double round robin")
    return sorted(pairs.values(), key=lambda m: (m["local_time"], m["home"]))


def stage(path: Path, directory: Path) -> Path:
    if path.stat().st_size > 5_000_000:
        raise ValueError("Oversized source")
    raw = path.read_bytes()
    if hashlib.sha256(raw).hexdigest() != SHA256:
        raise ValueError("Unexpected revision")
    rows = validate(json.loads(raw))
    directory.mkdir(parents=True, exist_ok=True)
    target = directory / f"en1-2022-{SHA256}.json"
    manifest = {
        "source": SOURCE,
        "sha256": SHA256,
        "licence": "public domain per OpenFootball",
        "production_eligible": False,
        "original_availability": None,
        "matches": rows,
    }
    if target.exists():
        existing = json.loads(target.read_bytes())
        existing.pop("staged_at")
        if existing != manifest:
            raise ValueError("Conflicting staged content")
        return target
    manifest["staged_at"] = datetime.now(timezone.utc).isoformat()
    with NamedTemporaryFile(dir=directory, delete=False) as out:
        out.write(json.dumps(manifest, ensure_ascii=False, sort_keys=True).encode())
    temp = Path(out.name)
    try:
        target.hardlink_to(temp)
    finally:
        temp.unlink()
    return target


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("snapshot", type=Path)
    print(stage(parser.parse_args().snapshot, Path("ml/data/openfootball")))
