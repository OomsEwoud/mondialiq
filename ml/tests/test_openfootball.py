import hashlib
import json
from datetime import datetime, timedelta
from itertools import permutations

import pytest

from ml import openfootball


def season():
    return {
        "name": "English Premier League 2022/23",
        "matches": [
            {
                "team1": str(h),
                "team2": str(a),
                "date": "2022-08-01",
                "time": (datetime(2022, 8, 1) + timedelta(minutes=i)).strftime("%H:%M"),
                "score": {"ft": [0, 1]},
            }
            for i, (h, a) in enumerate(permutations(range(20), 2))
        ],
    }


def test_pinned_staging_is_idempotent_and_isolated(tmp_path, monkeypatch):
    path = tmp_path / "raw.json"
    path.write_text(json.dumps(season()))
    monkeypatch.setattr(
        openfootball, "SHA256", hashlib.sha256(path.read_bytes()).hexdigest()
    )
    target = openfootball.stage(path, tmp_path)
    before = target.read_bytes()
    assert len(json.loads(before)["matches"]) == 380
    assert not json.loads(before)["production_eligible"]
    assert openfootball.stage(path, tmp_path).read_bytes() == before
    path.write_text("{}")
    with pytest.raises(ValueError, match="revision"):
        openfootball.stage(path, tmp_path)


def test_archive_refuses_missing_duplicate_and_bad_results():
    data = season()
    row = data["matches"].pop()
    with pytest.raises(ValueError, match="Incomplete"):
        openfootball.validate(data)
    data["matches"].append(data["matches"][0])
    with pytest.raises(ValueError, match="Duplicate"):
        openfootball.validate(data)
    row["score"]["ft"] = [True, 0]
    data["matches"][-1] = row
    with pytest.raises(ValueError, match="Invalid score"):
        openfootball.validate(data)
