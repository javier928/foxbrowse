import os
import subprocess
import shutil

def list_files_by_letter():
    # 1. Ask the user for a letter
    print(" ")
    letter = input("\033[96mWhat letter do you want to use to display filenames beginning with that letter (a...z)? ").strip().lower()

    if len(letter) != 1 or not letter.isalpha():
        print("Please enter a single letter.")
        return

    # 2. Clear the screen
    # 'clear' is the standard Linux command to reset the terminal view
    subprocess.run(['clear'])

    # 3. Get files beginning with that letter (case-insensitive)
    # We filter the current directory list
    files = [f for f in os.listdir('.') if f.lower().startswith(letter)]

    if not files:
        print(f"No files found starting with '{letter}'.")
    else:
        print(" ")
        YELLOW = "\033[93m"
        RESET = "\033[0m"
        print(f"{YELLOW}Working folder: {os.getcwd()}{RESET}")
        print()
        print(f"\033[96mFiles starting with '{letter}':\n")
        
        # 4. Display in two columns with alternating colors
        # ANSI escape codes for colors
        CYAN = "\033[96m"
        RESET = "\033[0m"
        CYANYELLOW="\033[93m" 

        # We determine the padding based on the longest filename for clean columns
        col_width = max(len(f) for f in files) + 2

        for i in range(0, len(files), 2):
            row = ""
            for j in range(2):
                if i + j < len(files):
                    filename = files[i + j]
                    # Apply cyan to every other file (index 1, 3, 5...)
                    color = CYANYELLOW if (i + j) % 2 != 0 else RESET
                    row += f"{color}{filename:<{col_width}}{RESET}"
            print(row)

    # 5. Display free disk space
    print("\n" + "-"*30)
    # shutil.disk_usage returns bytes, so we convert to GB
    total, used, free = shutil.disk_usage(".")
    print(f"Free space available: {free / (1024**3):.2f} GB")
    print("" + "-"*30)
    print(" ")

if __name__ == "__main__":
    list_files_by_letter()
