---
license: cc-by-nc-4.0
language:
  - en
pretty_name: Open Source Shakespeare, as SQLite
tags:
  - shakespeare
  - literature
  - drama
  - poetry
  - sqlite
size_categories:
  - 10K<n<100K
---

# Open Source Shakespeare, as SQLite

The works of Shakespeare from [Open Source Shakespeare](https://www.opensourceshakespeare.org/), as
one SQLite file: 43 works, 945 chapters (scenes, and the parts of the poems), 1,266 characters and
35,465 paragraphs (speeches, stage directions and lines of the poems).

[Bardado](https://github.com/survos-sites/bard), a Symfony application, builds it with `app:load` from
the `oss-textdb.zip` of Open Source Shakespeare, and downloads it when it runs in a browser, on PHP
compiled to WebAssembly.

## Tables

| Table | Rows | What it holds |
| --- | ---: | --- |
| `bard_work` | 43 | A play or a poem: its title, year, genre, word and paragraph counts |
| `bard_chapter` | 945 | A scene (`section` is the act) or a part of a poem, with its `description`, the location of a scene |
| `bard_character` | 1,266 | A character: name, abbreviation, description and number of speeches |
| `bard_paragraph` | 35,465 | A speech or a stage direction: its work, chapter, character, `ordinal` (its order), text, and word count |

```bash
sqlite3 bard.sqlite "SELECT title, year, genre FROM bard_work ORDER BY year"
```

```python
import sqlite3
from huggingface_hub import hf_hub_download

path = hf_hub_download("museado/bard-sqlite", "bard.sqlite", repo_type="dataset")
db = sqlite3.connect(path)
for title, year in db.execute("SELECT title, year FROM bard_work ORDER BY year LIMIT 5"):
    print(year, title)
```

## License and attribution

The Shakespeare texts themselves are in the public domain. The database, concordance, structure and
related data of Open Source Shakespeare are licensed under the
[Creative Commons Attribution-NonCommercial 4.0 International license](https://creativecommons.org/licenses/by-nc/4.0/):
this file is too. **Non-commercial use only.**

Attribution: Originally from Open Source Shakespeare, George Mason University,
https://www.opensourceshakespeare.org/.
