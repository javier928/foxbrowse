import shutil
import subprocess
import sys
import webbrowser


HTML_ADDRESS = "http://localhost/zx1_menu/index.html"


def launch_game():
    if sys.platform.startswith("linux"):
        xdg_open = shutil.which("xdg-open")
        if xdg_open:
            result = subprocess.run(
                [xdg_open, HTML_ADDRESS],
                capture_output=True,
                text=True,
                check=False,
            )
            if result.returncode == 0:
                return

            error = result.stderr.strip()
        else:
            error = "xdg-open is not installed"
    else:
        error = ""

    if webbrowser.open(HTML_ADDRESS):
        return

    raise RuntimeError(
        f"Could not open {HTML_ADDRESS}. "
        f"Install/configure a browser and an opener such as xdg-open. {error}"
    )


if __name__ == "__main__":
    launch_game()
