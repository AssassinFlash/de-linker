"""One sales count per Woo product before applying procurement intent."""

from __future__ import annotations

from typing import cast

from .canonical import Json, Object
from .errors import InvalidInput
from .wire_numbers import MAX_WIRE_NUMBER


def product_bill(lines: list[Object]) -> list[Object]:
    """Preserve order, unit bindings and uncounted rows of a provisional bill."""
    result: list[Object] = []
    by_id: dict[int, Object] = {}
    for line in lines:
        # Partial selections also carry customer-owned or pending references.
        if line.get("handling", "woo_product") != "woo_product":
            result.append(dict(line))
            continue
        pid = line.get("product_id")
        if type(pid) is not int or not 0 < pid <= MAX_WIRE_NUMBER:
            raise InvalidInput("invalid selected product identity")
        amount = line.get("quantity")
        if amount is not None and (
            type(amount) is not int or not 0 < amount <= MAX_WIRE_NUMBER
        ):
            raise InvalidInput("plant material quantity exceeds interoperable integers")
        if pid not in by_id:
            row = dict(line)
            for key in ("unit_ids", "group_ids"):
                if key in row:
                    row[key] = list(cast(list[Json], row[key]))
            by_id[pid] = row
            result.append(row)
            continue
        row = by_id[pid]
        if row.get("basis") != line.get("basis"):
            row["basis"] = "plant_allocations"
        previous = row.get("quantity")
        if type(previous) is int and type(amount) is int:
            if previous + amount > MAX_WIRE_NUMBER:
                raise InvalidInput(
                    "plant material quantity exceeds interoperable integers"
                )
            row["quantity"] = previous + amount
        else:
            row["quantity"] = None
        for key in ("unit_ids", "group_ids"):
            if key in line:
                cast(list[Json], row.setdefault(key, [])).extend(
                    cast(list[Json], line[key])
                )
    return result
