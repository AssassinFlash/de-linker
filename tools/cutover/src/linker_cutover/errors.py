"""Errors shared by the local and hosted cutover operations."""


class CutoverError(RuntimeError):
    """A step could not run, or a check it makes failed."""
