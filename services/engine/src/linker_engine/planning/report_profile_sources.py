"""Materialize each retained PV witness once, preserving every scoped use."""

from __future__ import annotations

from typing import cast

from .assets import Asset
from .canonical import Json, Object
from .errors import InvalidInput, VersionUnavailable
from .frozen_documents import FrozenDocuments
from .geometric_pv_inputs import MODEL_V3
from .geometric_pv_inputs import PROFILE_PURPOSE as GEOMETRIC_PV_PURPOSE
from .geometric_pv_report import geometric_pv_reference
from .pv_profile_preparation import PROFILE_PURPOSE as PVLIB_PURPOSE
from .pvgis_known_inputs import PROFILE_PURPOSE as KNOWN_AC_PURPOSE
from .pvgis_reference_profile import PROFILE_PURPOSE as ROOF_AC_PURPOSE
from .pvgis_reference_profile import prepared_reference_profile, reference_bundle
from .records import Run
from .report_overview import comparison_months, profile_months
from .report_pv_components import pv_components
from .report_pvlib import pvlib_reference
from .report_run_inputs import pinned_assets
from .workspace import Workspace

# The order and dependency prefixes are part of the frozen report format.
_REFERENCES = {
    KNOWN_AC_PURPOSE: ("pvgis_known_ac_references", "pvgis_known"),
    ROOF_AC_PURPOSE: ("pvgis_roof_ac_references", "pvgis_reference"),
    PVLIB_PURPOSE: ("pvlib_references", "pvlib_reference"),
    GEOMETRIC_PV_PURPOSE: ("geometric_pv_references", "geometric_pv_reference"),
}


class ReportProfiles:
    """Share frozen presentation data only after each binding's own checks."""

    def __init__(self, workspace: Workspace) -> None:
        self.blobs = workspace.blobs
        self.documents = FrozenDocuments(workspace.blobs)
        self._references: dict[str, dict[tuple[str, str, str, str | None], Object]] = {
            purpose: {} for purpose in _REFERENCES
        }
        self._components: dict[tuple[str, str, str | None], Object] = {}

    @staticmethod
    def supports(asset: Asset) -> bool:
        return asset.purpose in _REFERENCES

    def record(
        self,
        asset: Asset,
        run: Run,
        binding: str,
        *,
        comparison_role: str | None = None,
        converter_id: str | None = None,
    ) -> None:
        if asset.purpose != KNOWN_AC_PURPOSE and not isinstance(
            asset.metadata.get("woo_module_inputs"), dict
        ):
            raise InvalidInput(
                "prepare a PV profile from the current Woo-maintained module"
            )
        key = (asset.id, asset.content_sha256, asset.metadata_sha256, converter_id)
        references = self._references[asset.purpose]
        if key not in references:
            details = self._details(asset, converter_id)
            references[key] = {
                **details,
                "asset_id": asset.id,
                "content_sha256": asset.content_sha256,
                "metadata_sha256": asset.metadata_sha256,
                "used_by": [],
            }
            parts = details.get("pv_components")
            if isinstance(parts, dict):
                self._components[
                    (asset.content_sha256, asset.metadata_sha256, converter_id)
                ] = parts

        cast(list[Json], references[key]["used_by"]).append(
            {
                "run_id": run.id,
                "revision": run.revision,
                "binding": binding,
                **({"converter_id": converter_id} if converter_id is not None else {}),
                **({"comparison_role": comparison_role} if comparison_role else {}),
            }
        )

    def _details(self, asset: Asset, converter_id: str | None) -> Object:
        raw = asset.content_sha256
        metadata = asset.metadata
        if asset.purpose == GEOMETRIC_PV_PURPOSE:
            return geometric_pv_reference(self.blobs, raw, metadata, self.documents)
        if asset.purpose == PVLIB_PURPOSE:
            return pvlib_reference(self.blobs, raw, metadata, converter_id=converter_id)
        profile = prepared_reference_profile(self.blobs, raw, metadata, self.documents)
        bundle = reference_bundle(self.blobs, raw, metadata, self.documents)
        result: Object = {
            "parameters": bundle["parameters"],
            "profile_summary": metadata["interpretation"],
            "monthly_energy": profile_months(profile),
            "arrays": cast(Object, bundle["manifest"])["arrays"],
            "dependencies": metadata["dependencies"],
        }
        if asset.purpose == KNOWN_AC_PURPOSE:
            return {**result, "site": bundle["site"], "basis": "customer_declared"}
        return {
            **result,
            "geometry_sha256": metadata["geometry_sha256"],
            "woo_module_inputs": bundle["woo_module_inputs"],
            "pv_components": self.components(raw, asset.metadata_sha256, metadata),
        }

    def components(
        self,
        raw_sha: str,
        metadata_sha: str,
        metadata: Object,
        *,
        converter_id: str | None = None,
    ) -> Object:
        key = (raw_sha, metadata_sha, converter_id)
        if key not in self._components:
            self._components[key] = pv_components(
                self.blobs,
                raw_sha,
                metadata,
                converter_id=converter_id,
                documents=self.documents,
            )
        return self._components[key]

    def fields(self) -> Object:
        return {
            _REFERENCES[purpose][0]: list(values.values())
            for purpose, values in self._references.items()
            if values
        }

    def equipment_bases(self) -> Object:
        """Only a verified series I–V bundle can contribute an inverter proof."""
        bases: Object = {}
        for ref in self._references[GEOMETRIC_PV_PURPOSE].values():
            if ref["model"] != MODEL_V3:
                continue
            # geometric_pv_reference verified the equipment hash against the
            # electrical inputs, asset manifest, retained metadata and panels.
            proof = cast(Object, ref["dependencies"]).get("woo.equipment_inputs")
            if not isinstance(proof, str):
                raise VersionUnavailable("the series PV equipment proof is missing")
            bases[f"pv_equipment.{ref['asset_id']}"] = proof
        return bases

    def dependencies(self) -> Object:
        result: Object = {}
        for purpose, values in self._references.items():
            for index, reference in enumerate(values.values()):
                prefix = f"{_REFERENCES[purpose][1]}.{index}"
                if purpose != PVLIB_PURPOSE:
                    result[f"{prefix}.manifest"] = reference["content_sha256"]
                result[f"{prefix}.metadata"] = reference["metadata_sha256"]
                for name, sha in cast(Object, reference["dependencies"]).items():
                    result[f"{prefix}.{name}"] = sha
        return result

    def monthly(self, equipment_source_run: Run | None) -> Json:
        retained_profiles = [
            ref
            for entries in self._references.values()
            for ref in entries.values()
            if any(
                "comparison_role" not in use
                for use in cast(list[Object], ref["used_by"])
            )
        ]
        monthly = (
            retained_profiles[0].get("monthly_energy")
            if len(retained_profiles) == 1
            else None
        )
        if equipment_source_run and len(retained_profiles) <= 1:
            monthly = comparison_months(
                self.blobs,
                pinned_assets(equipment_source_run),
                monthly if isinstance(monthly, dict) else None,
            )
        return monthly
