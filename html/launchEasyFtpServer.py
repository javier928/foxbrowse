import os
import sys
import time
from pathlib import Path
from pyftpdlib.authorizers import DummyAuthorizer
from pyftpdlib.handlers import FTPHandler
from pyftpdlib.servers import FTPServer


def commodore_print(text, delay=0.04):
    """Print text in cyan with a retro Commodore typewriter effect."""
    # Enable ANSI escape sequences on Windows terminals
    if os.name == "nt":
        os.system("")

    cyan = "\033[96m"
    reset = "\033[0m"

    sys.stdout.write(cyan)
    for char in text:
        sys.stdout.write(char)
        sys.stdout.flush()
        time.sleep(delay)
    sys.stdout.write(reset + "\n")
    sys.stdout.flush()


def main():
    working_dir = str(Path.cwd())

    # Retro cyan typewriter warning + 2-second pause
    commodore_print(f"Preparing folder {working_dir}...")
    time.sleep(2)

    authorizer = DummyAuthorizer()
    # Anonymous user: read + write ("elradfmwMT")
    authorizer.add_anonymous(working_dir, perm="elradfmwMT")

    handler = FTPHandler
    handler.authorizer = authorizer

    # Listen on all interfaces on port 2121
    server = FTPServer(("0.0.0.0", 2121), handler)
    print(f"Serving '{working_dir}' on ftp://0.0.0.0:2121 (Ctrl+C to stop)")
    server.serve_forever()


if __name__ == "__main__":
    main()