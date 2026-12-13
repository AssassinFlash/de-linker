"""One module's full-axis physical inputs and completed diagnostic record."""

from __future__ import annotations

from dataclasses import dataclass, field, replace
from typing import cast

from .canonical import Json, Object
from .errors import InvalidInput
from .geometric_pv_diffuse import ModuleDiffuseVisibility
from .geometric_pv_modules import ModuleFrame
from .model_numbers import canonical_witness_in_place
from .pv_arrays import GenerationArray
from .pv_parameters import PvArrayParameters, PvModuleParameters
from .pv_physics import ArrayPower, DiffuseFractions, Vector, array_power
from .pv_weather import WeatherSeries


@dataclass(eq=False)
class ModuleExposure:
    fractions: Vector
    diffuse: ModuleDiffuseVisibility | None
    visible: list[Json] = field(default_factory=list)
    statuses: list[Json] = field(default_factory=list)
    deltas: list[Json] = field(default_factory=list)

    def record(self, ordinal: int, row: Object) -> None:
        fine = row["fine"]
        fraction = fine["visible_fraction"] if isinstance(fine, dict) else None
        # No geometric fraction at night or on the back face. Keep null in
        # the witness and use a zero direct-irradiance multiplier.
        self.fractions[ordinal] = (
            float(cast(float, fraction)) if fraction is not None else 0
        )
        self.visible.append(fraction)
        self.statuses.append(str(row["status"]))
        self.deltas.append(row["observed_absolute_delta"])

    def matches(self, previous: ModuleExposure) -> bool:
        """Within a single array, compare all varying inputs, before spelling."""
        return (
            self.diffuse == previous.diffuse
            and self.fractions.tobytes() == previous.fractions.tobytes()
            and self.visible == previous.visible
            and self.statuses == previous.statuses
            and self.deltas == previous.deltas
        )

    def response(
        self,
        identifier: str,
        array: GenerationArray,
        parameters: PvArrayParameters,
        module: PvModuleParameters,
        weather: WeatherSeries,
        solar: dict[str, Vector],
        *,
        series: bool,
    ) -> tuple[ArrayPower, ModuleFrame]:
        visibility = self.diffuse
        output = array_power(
            replace(
                array,
                module_ids=(identifier,),
                stc_power_w=array.stc_power_w / len(array.module_ids),
            ),
            parameters,
            module,
            weather,
            solar,
            direct_beam_fraction=self.fractions,
            diffuse_fractions=(
                None
                if visibility is None
                else DiffuseFractions(
                    visibility.isotropic, visibility.horizon, visibility.ground
                )
            ),
        )
        # Preserve original values for subsequent comparisons. Only finished
        # diagnostics are rounded, never the vectors used for DC or string I-V.
        row: Object = {
            **output.witness,
            "module_id": identifier,
            "geometric_visible_fraction": self.visible.copy(),
            "geometric_status": self.statuses,
            "observed_grid_delta": self.deltas.copy(),
        }
        if series:
            row["independent_pvwatts_reference_w"] = row.pop("dc_available_w")
        if visibility is not None:
            row["accepted_directions"] = cast(Object, visibility.accepted_directions)
            row["blocked_samples"] = visibility.blocked_samples
        frame = ModuleFrame.from_row(canonical_witness_in_place(row))
        if frame is None:
            raise InvalidInput("inconsistent module witness")
        return output, frame
