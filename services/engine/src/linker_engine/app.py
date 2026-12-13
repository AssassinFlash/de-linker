"""Public ASGI entry and the stable preflight imports used by retained releases."""

from .site_http import create_app
from .site_services import SOURCE, Services, Settings

__all__ = ["SOURCE", "Services", "Settings", "app", "create_app"]

app = create_app()
