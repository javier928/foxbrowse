from collections.abc import Sequence
import getpass
import mimetypes
import smtplib
import sys
import termios
import tty
import time
from email.message import EmailMessage
from pathlib import Path

SMTP_SERVER = "smtp.titan.email"
SMTP_PORT = 465  # SSL/TLS port used earlier in this session
SENDER_EMAIL = "files@gq.brownbook.cloud"
RECIPIENT_EMAIL = "javier928@gmail.com"
DEFAULT_FILE = "send.py"

CYAN = "\033[36m"
GREEN = "\033[32m"
RESET = "\033[0m"


def display_loading_setup() -> None:
    """Display a retro green typewriter-style loading message."""
    print(GREEN, end="", flush=True)
    for character in "Loading setup...":
        print(character, end="", flush=True)
        time.sleep(0.08)
    print(RESET)


def display_retro_message(message: str, color: str) -> None:
    """Display a message in a retro typewriter style."""
    print(color, end="", flush=True)
    for character in message:
        print(character, end="", flush=True)
        time.sleep(0.08)
    print(RESET)


def read_yes_no_or_escape(prompt: str) -> bool:
    """Prompt for Y/Enter (True) or N/Escape (False)."""
    if not sys.stdin.isatty():
        while True:
            answer = input(prompt).strip().lower()
            if answer in ("", "y", "yes"):
                return True
            if answer in ("n", "no"):
                return False
            print("Please answer 'y' or 'n'.")

    print(prompt, end="", flush=True)
    fd = sys.stdin.fileno()
    old_settings = termios.tcgetattr(fd)
    ch = ""
    try:
        tty.setraw(fd)
        while True:
            ch = sys.stdin.read(1)
            if ch in ("\r", "\n", "y", "Y"):
                result = True
                break
            if ch in ("\x1b", "n", "N"):
                result = False
                break
    finally:
        termios.tcsetattr(fd, termios.TCSADRAIN, old_settings)

    print(ch if ch in ("y", "Y", "n", "N") else "")
    return result


def create_email_message(
    recipient: str,
    subject: str,
    body: str,
    attachments: Sequence[str | Path] | None = None,
) -> EmailMessage:
    """Build an email message with optional file attachments."""
    msg = EmailMessage()
    msg["From"] = SENDER_EMAIL
    msg["To"] = recipient
    msg["Subject"] = subject
    msg.set_content(body)

    for attachment in attachments or ():
        selected_path = Path(attachment)
        mime_type, _ = mimetypes.guess_type(str(selected_path))
        if mime_type:
            maintype, subtype = mime_type.split("/", 1)
        else:
            maintype, subtype = "application", "octet-stream"

        msg.add_attachment(
            selected_path.read_bytes(),
            maintype=maintype,
            subtype=subtype,
            filename=selected_path.name,
        )

    return msg


def send_email(
    recipient: str,
    subject: str,
    body: str,
    password: str,
    attachments: Sequence[str | Path] | None = None,
) -> bool:
    """Send an email with an optional sequence of file attachments."""
    try:
        msg = create_email_message(recipient, subject, body, attachments)
        with smtplib.SMTP_SSL(SMTP_SERVER, SMTP_PORT, timeout=30) as server:
            server.login(SENDER_EMAIL, password)
            server.send_message(msg)
    except (OSError, smtplib.SMTPException, ValueError) as exc:
        print(f"Failed to send email: {exc}", file=sys.stderr)
        return False

    print(f"{GREEN}Email sent to {recipient}.{RESET}")
    return True


def main() -> int:
    display_loading_setup()
    current_dir = Path.cwd()
    selected_path = current_dir / DEFAULT_FILE

    print(f"{CYAN}Current folder: {current_dir}{RESET}")
    print(f"Warning: The file must be located in the current folder ({current_dir}).")

    while True:
        answer = input(f"{CYAN}Do you want to send another file instead of '{DEFAULT_FILE}'? (y/n): {RESET}").strip().lower()
        if answer in ("y", "yes", "s", "si", "sí"):
            chosen_name = input("Enter the name of the file in the current folder: ").strip()
            if not chosen_name:
                print("Filename cannot be empty. Try again.")
                continue

            candidate_path = current_dir / Path(chosen_name).name
            if not candidate_path.is_file():
                print(f"Error: '{chosen_name}' was not found in {current_dir}. Try again.")
                continue

            selected_path = candidate_path
            break
        elif answer in ("n", "no"):
            if not selected_path.is_file():
                print(f"Error: Default file '{DEFAULT_FILE}' not found in {current_dir}", file=sys.stderr)
                return 1
            break
        else:
            print("Please answer 'y' or 'n'.")

    password = getpass.getpass(f"Enter password for {SENDER_EMAIL}: ")
    if not password:
        print("Error: Password cannot be empty.", file=sys.stderr)
        return 1

    subject = f"Envio de archivo {selected_path.name}"
    body = f"Se adjunta el archivo {selected_path.name}."
    display_retro_message("Sending...", CYAN)
    if not send_email(RECIPIENT_EMAIL, subject, body, password, [selected_path]):
        return 1

    while read_yes_no_or_escape(f"{CYAN}Do you want to send a copy to another recipient? (Y/n): {RESET}"):
        new_recipient = input("Enter the email of the new recipient: ").strip()
        if not new_recipient:
            print("Recipient email cannot be empty. Try again.")
            continue
        display_retro_message("Sending...", CYAN)
        if not send_email(new_recipient, subject, body, password, [selected_path]):
            return 1

    display_retro_message("Session finished.", GREEN)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
