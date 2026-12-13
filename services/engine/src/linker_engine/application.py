"""Deployment entry: private project RPC plus the unchanged site engine app."""

from .planning.http_host import EngineApplications, configured_private_app
from .site_http import create_app

app = EngineApplications(
    create_app(),
    configured_private_app(),
)
