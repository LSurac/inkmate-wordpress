"""Writes the German .po from the texts in the code and the pairs in dev/german.txt; a text without a translation fails."""
import json
import pathlib
import re
import sys

ROOT = pathlib.Path(__file__).parent.parent
CALL = re.compile(r"(?:esc_html_|esc_attr_|_)_\(\s*'((?:[^'\\]|\\.)*)'\s*,\s*'inkmate-partien'")
PLURAL = re.compile(r"_n\(\s*'((?:[^'\\]|\\.)*)'\s*,\s*'((?:[^'\\]|\\.)*)'")
HEADER = '''msgid ""
msgstr ""
"Project-Id-Version: Inkmate Partien\\n"
"Language: de_DE\\n"
"MIME-Version: 1.0\\n"
"Content-Type: text/plain; charset=UTF-8\\n"
"Content-Transfer-Encoding: 8bit\\n"
"Plural-Forms: nplurals=2; plural=(n != 1);\\n"
"X-Domain: inkmate-partien\\n"
'''


def quoted(text):
    return '"' + text.replace("\\", "\\\\").replace('"', '\\"') + '"'


def main():
    pairs = {}
    for line in (ROOT / "dev/german.txt").read_text(encoding="utf-8").splitlines():
        if line.strip():
            english, german = line.split(" = ", 1)
            pairs[english] = german
    code = "\n".join(path.read_text(encoding="utf-8") for path in sorted((ROOT / "inkmate-partien").rglob("*.php")))
    plain = [match.replace("\\'", "'") for match in CALL.findall(code)]
    plurals = [(one, many) for one, many in PLURAL.findall(code)]
    plain.append("Shows your chess club's season, team matches and games from Inkmate. New games appear by themselves.")
    block = json.loads((ROOT / "inkmate-partien/block/block.json").read_text(encoding="utf-8"))
    needed = [block["description"]] + list(dict.fromkeys(plain)) + [text for pair in plurals for text in pair]
    missing = [text for text in needed if text not in pairs]
    unused = [text for text in pairs if text not in needed]
    if missing or unused:
        sys.exit("Missing:\n" + "\n".join(missing) + "\nUnused:\n" + "\n".join(unused))
    entries = [f"msgid {quoted(text)}\nmsgstr {quoted(pairs[text])}\n" for text in dict.fromkeys(plain)]
    entries += [
        f"msgid {quoted(one)}\nmsgid_plural {quoted(many)}\nmsgstr[0] {quoted(pairs[one])}\nmsgstr[1] {quoted(pairs[many])}\n"
        for one, many in dict.fromkeys(plurals)
    ]
    # WordPress looks up the texts of block.json with a context.
    description = block["description"]
    entries.append(f'msgctxt "block description"\nmsgid {quoted(description)}\nmsgstr {quoted(pairs[description])}\n')
    target = ROOT / "inkmate-partien/languages/inkmate-partien-de_DE.po"
    target.write_text(HEADER + "\n" + "\n".join(entries), encoding="utf-8", newline="\n")
    print(len(entries), "texts")


main()
