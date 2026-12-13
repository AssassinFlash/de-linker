"""Typed lifecycle failures; transport adapters map them without exposing other owners."""

import logging
import re
from collections.abc import Sequence


class PlanningError(Exception):
    """A recoverable, named planning operation failure."""

    code = "planning_error"


def log_unavailable(job_id: str, phase: str, error: PlanningError) -> None:
    """Locate a failed immutable read without logging customer or credential data."""
    frame = error.__traceback__
    if frame is None:
        return
    while frame.tb_next is not None:
        frame = frame.tb_next
    logging.getLogger(__name__).warning(
        "planning job %s version_unavailable during %s at %s.%s:%d",
        job_id,
        phase,
        frame.tb_frame.f_globals.get("__name__"),
        frame.tb_frame.f_code.co_name,
        frame.tb_lineno,
    )


class NotFound(PlanningError):
    """Missing and unauthorised references have the same public response."""

    code = "not_found"


class ProjectRevisionNotFound(NotFound):
    code = "project_revision_not_found"


class Conflict(PlanningError):
    """A revision, idempotency key or immutable record conflicts."""

    code = "conflict"


class PreparedHandoff(Conflict):
    code = "prepared_handoff"


class InquiryChanged(Conflict):
    code = "inquiry_changed"


class EvaluationRevisionChanged(Conflict):
    """A new evaluation was refused before writing a run or receipt."""

    code = "evaluation_revision_changed"


class ProductEvidenceChanged(Conflict):
    """A new action was refused because its current Woo evidence changed."""

    code = "product_evidence_changed"


class LeaseLost(PlanningError):
    """This worker can no longer publish or renew this attempt."""

    code = "lease_lost"


class VersionUnavailable(PlanningError):
    """Pinned bytes or a supported schema version cannot be read."""

    code = "version_unavailable"


class StorageUnavailable(PlanningError):
    """A new allocation would consume the workspace host's recovery headroom."""

    code = "storage_unavailable"


class ServiceDraining(PlanningError):
    """An operator closed new evaluation admission while preserving old work."""

    code = "service_draining"


class InvalidInput(PlanningError):
    """The command is not finite JSON or has an invalid lifecycle parameter."""

    code = "invalid_input"

    def __init__(self, message: str, *, fields: Sequence[str] = ()) -> None:
        super().__init__(message)
        # Schema field paths are public names, never row values. Without them a
        # refusal names no cause, and every diagnosis has to read the code again.
        for name in fields:
            if not re.fullmatch(r"[A-Za-z_][A-Za-z0-9_.\[\]]*", name):
                raise ValueError("public field name must be a schema path")
        self.public_fields: tuple[str, ...] = tuple(fields)


class GeometricPvExpandedScopeRequired(InvalidInput):
    """The request exceeds ordinary limits and the measured expanded scope."""

    code = "geometric_pv_expanded_scope_required"


class ExpandedResourceUnavailable(PlanningError):
    """The isolated expanded task could not run within its host envelope."""

    code = "expanded_resource_unavailable"


class ReportSourceExportRequired(InvalidInput):
    """A source retained by the report does not permit export."""

    code = "report_source_export_required"


class ProjectInputContractRequired(InvalidInput):
    """An unaware editor was refused before replacing complete project inputs."""

    code = "project_input_contract_required"


class NumericalFailure(PlanningError):
    """A calculation produced values outside finite numerical representation."""

    code = "numerical_failure"


class EvidenceMissing(PlanningError):
    """A requested physical path lacks explicit supporting parameters."""

    code = "evidence_missing"

    def __init__(
        self,
        message: str,
        *,
        product_id: int | None = None,
        fact_id: str | None = None,
        constraint_id: str | None = None,
    ) -> None:
        super().__init__(message)
        self.public_details: dict[str, str | int] = {}
        if product_id is not None:
            if type(product_id) is not int or product_id <= 0:
                raise ValueError(
                    "public evidence product ID must be a positive integer"
                )
            self.public_details["product_id"] = product_id
        for key, value in (("fact_id", fact_id), ("constraint_id", constraint_id)):
            if value is not None:
                if not re.fullmatch(r"[a-z][a-z0-9_.:-]*", value):
                    raise ValueError(
                        "public evidence identity must be a canonical field/constraint ID"
                    )
                self.public_details[key] = value


class MethodDomainExceeded(PlanningError):
    """The requested physical topology/mode is outside this model's domain."""

    code = "method_domain_exceeded"


class RetryableExecution(PlanningError):
    """A known, explicitly classified transient source/transport failure."""

    code = "source_unavailable"
