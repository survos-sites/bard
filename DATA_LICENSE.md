# Data license and provenance

The tables read from `data/oss-textdb.zip` were downloaded from [Open Source Shakespeare](https://www.opensourceshakespeare.org/downloads/).

The Shakespeare texts themselves are public domain. Open Source Shakespeare's database, concordance, structure, and related data are licensed under the [Creative Commons Attribution-NonCommercial 4.0 International license](https://creativecommons.org/licenses/by-nc/4.0/).

Attribution: Originally from Open Source Shakespeare, George Mason University, https://www.opensourceshakespeare.org/.

The application source code is licensed separately; its license does not change the terms governing the dataset.

The OSS archive and its database are excluded from Git. Any S3 or Hugging Face publication must retain this license, attribution, and non-commercial restriction. The downloadable OSS PHP site is used only as behavioral and data-model reference.

## Additional editions and commentary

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

Character references in resources/characters.json join OSS cast membership to ShakeDraCor person names within each work. Wikidata supplies linked identifiers and English Wikipedia sitelinks. The Commons imageinfo filter retains files marked public domain and records the file description link and artist when available. Each image is an interpretation and may depict a historical namesake. Consult the linked file page before reuse.
