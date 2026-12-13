"""Exact JSON and diagnostic contracts on the long vectors emitted by a roof."""

import math
from decimal import ROUND_HALF_EVEN, Decimal
from typing import Any

import pytest

from linker_engine.planning import canonical
from linker_engine.planning.errors import InvalidInput, VersionUnavailable
from linker_engine.planning.model_numbers import derived_witness_number


def test_replay_validates_an_annual_vector_without_one_recursive_call_per_hour(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    original = canonical._validate
    calls = 0

    def count(value: object) -> None:
        nonlocal calls
        calls += 1
        original(value)

    monkeypatch.setattr(canonical, "_validate", count)
    years: list[canonical.Json] = [float(i) / 13 if i % 2 else 0 for i in range(8760)]
    raw = canonical.encode({"hourly": years})
    assert canonical.decode_object(raw)["hourly"] == years
    assert calls < 20


@pytest.mark.parametrize(
    "bad", [b"NaN", b"Infinity", b"-1e340", b'"\\ud800"', b'{"\\ud800": 4}']
)
def test_bad_final_element_in_long_array_is_never_masked(bad: bytes) -> None:
    with pytest.raises(VersionUnavailable):
        canonical.decode_object(b'{"x":[' + b"1.0," * 8759 + bad + b"]}")


def test_long_vector_cannot_admit_non_json_objects_or_infinite_values() -> None:
    class Impostor(float):
        pass

    for value in (Impostor(3.0), math.inf, -math.inf, math.nan, object(), "\ud800"):
        vector: list[Any] = [0.5] * 8759 + [value]
        with pytest.raises(InvalidInput):
            canonical.encode({"hourly": vector})
    mixed: list[Any] = [1.0] * 33 + [True, False, None, 10**400, "x", {"n": 0}]
    assert canonical.decode_object(canonical.encode({"items": mixed}))["items"] == mixed


def test_decimal_storage_is_bit_identical_at_ties_and_exponent_boundaries() -> None:
    samples = [1234567890.5, 1234567891.5, 9999999999.5, 1e-310, 5e-324, 1.3e308]
    samples.extend(10.0**i for i in range(-307, 308, 3))
    for n in samples:
        for sample in (n, math.nextafter(n, 0.0), math.nextafter(n, math.inf)):
            for value in (sample, -sample):
                exact = Decimal.from_float(value)
                rounded = exact.quantize(
                    Decimal(1).scaleb(exact.adjusted() - 9), rounding=ROUND_HALF_EVEN
                )
                expected = float(rounded) or 0.0
                assert derived_witness_number(value).hex() == expected.hex()
