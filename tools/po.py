#!/usr/bin/env python3
"""Checks that every German catalogue is complete. Run after `composer pot`."""
import re, sys
bad = 0
for pot, po in (("plugin/languages/goo1-builder.pot", "plugin/languages/goo1-builder-de_DE.po"), ("theme/languages/goo1-base.pot", "theme/languages/de_DE.po")):
    entry = re.compile(r'^msgid (".*?")\n(?:msgid_plural ".*?"\n)?msgstr(?:\[0\])? (".*?")$', re.M)
    want = {m[0] for m in entry.findall(open(pot, encoding="utf-8").read())} - {'""'}
    have = dict(entry.findall(open(po, encoding="utf-8").read()))
    for text in sorted(want):
        if have.get(text, '""') == '""':
            print(f"{po}: missing {text}"); bad = 1
sys.exit(bad)
