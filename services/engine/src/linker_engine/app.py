"""ASGI entry for the public site alone."""

from .site_http import create_app

app = create_app()
