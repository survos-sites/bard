# Data license and provenance

Only the historical year and genre fields in `resources/play-metadata.json` and the public work keys are retained from [Open Source Shakespeare](https://www.opensourceshakespeare.org/downloads/), George Mason University, Eric M. Johnson ([CC BY-NC 4.0](https://creativecommons.org/licenses/by-nc/4.0/)). The older OSS experiment uses the separately downloaded archive. The play importer does not require it.

## Folger plays and commentary

The 37 compressed XML files in `resources/dracor/` are unmodified TEI documents from
[ShakeDraCor](https://github.com/dracor-org/shakedracor/tree/66efae847ba80c1d66cb346665117b1be3b790e5/tei),
derived from the [Folger Shakespeare Library editions](https://www.folgerdigitaltexts.org/download/).
Each retains its editorial credits and TEI header. The corpus license is
[CC BY-NC 3.0](https://creativecommons.org/licenses/by-nc/3.0/). The dialogue export
normalizes whitespace and groups speeches into passages for embedding.

English Wikipedia contributors wrote the article introductions in `resources/wikipedia/plays.json`
([CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/)). Each record names its article,
canonical URL, Wikidata item and exact revision. Open
`https://en.wikipedia.org/w/index.php?oldid=REVISION` for the cited version and its history.
The export combines these collections with separate origins and terms. Retain the applicable
attribution and license for each collection and its adaptations.

Character references in resources/characters.json use ShakeDraCor role IDs. [Wikidata](https://www.wikidata.org/wiki/Wikidata:Licensing) supplies CC0 labels, aliases, descriptions, gender, identifiers and English Wikipedia sitelinks. The Commons imageinfo filter retains files marked public domain and records the file description link and artist when available. Each image is an interpretation and may depict a historical namesake. Consult the linked file page before reuse.
