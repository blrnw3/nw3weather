"""IR gate must not treat a colour but grey-skied daytime frame as night/IR mode."""
import sys
from datetime import datetime, timedelta
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from sun_model.rules import Frame, IR_SMEAN, IR_MIN_EL, classify_day  # noqa: E402


def test_grey_overcast_sky_is_not_ir_when_foreground_has_colour():
    # 2026-12-01 noon: whole-frame Smean ~0.021 (grey sky) but lower-half saturation ~0.038.
    noon = datetime(2026, 12, 1, 12, 0, 0)
    sunrise = datetime(2026, 12, 1, 7, 44, 0)
    sunset = datetime(2026, 12, 1, 15, 54, 0)
    frames = []
    t = sunrise
    while t <= sunset:
        frames.append(Frame(t, p=0.01, ps=0.05, smean=0.021, s_fg=0.038))
        t += timedelta(minutes=1)
    grid = classify_day(frames, sunrise, sunset)
    ir = [m for m in grid if "ir" in m.flags]
    classified = [m for m in grid if m.value is not None]
    assert not ir, "grey overcast with colourful foreground should not be IR-gated, got %d" % len(ir)
    assert len(classified) > 0.9 * len(grid)


def test_low_foreground_saturation_still_gates_as_ir():
    noon = datetime(2026, 12, 1, 12, 0, 0)
    sunrise = datetime(2026, 12, 1, 11, 50, 0)
    sunset = datetime(2026, 12, 1, 12, 10, 0)
    frames = [Frame(sunrise + timedelta(minutes=i), p=0.01, ps=0.05, smean=0.02, s_fg=0.01)
              for i in range(21)]
    grid = classify_day(frames, sunrise, sunset)
    # minutes with el > 3 should be IR (December noon is well above that)
    mid = [m for m in grid if m.el > IR_MIN_EL]
    assert mid, "expected some minutes above IR_MIN_EL"
    assert all("ir" in m.flags for m in mid)
    assert all(m.value is None for m in mid)


def test_fg_smean_uses_lower_half_of_cache_grid():
    from sun_model.classify import fg_smean
    g = [0.0] * 16 + [0.0] * 8 + [0.04] * 8  # sky rows 0-1 unsaturated, rows 2-3 = 0.04
    assert abs(fg_smean({"smean": 0.02, "g": g}) - 0.04) < 1e-9
    assert fg_smean({"smean": 0.02, "g": []}) == 0.02


if __name__ == "__main__":
    test_grey_overcast_sky_is_not_ir_when_foreground_has_colour()
    test_low_foreground_saturation_still_gates_as_ir()
    test_fg_smean_uses_lower_half_of_cache_grid()
    print("ok")
