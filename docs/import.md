# Folger play import

Bardado reads the 37 plays in the checked-in ShakeDraCor manifest. No archive download or dump parser runs during import. The historical work keys keep existing links stable. Approximate year and broad genre come from the pinned catalog metadata, not the XML publication date. See [data licenses](../DATA_LICENSE.md).

Poetry is outside this import. Missing entries are the Sonnets, A Lover’s Complaint, The Passionate Pilgrim, The Phoenix and the Turtle, The Rape of Lucrece and Venus and Adonis.

## Build and migration

Use an empty PostgreSQL database for the first build. Keep the previous database for rollback because paragraph numbers and character identifiers change. Run the schema migrations, then run the following commands against the new database. Use a separate search prefix for an isolated verification build.

```sh
php bin/console app:load
php bin/console elastic:index:rebuild bard_characters --keep-old
php bin/console elastic:index:rebuild bard_works --keep-old
php bin/console bard:lantern comedyerrors
```

The import stores role counts in the same transaction as the corpus. A populated database is skipped by default. The explicit --force option replaces the existing corpus. Run bard:characters to refresh the bundled character metadata after changing the TEI or correction rules. This step uses Wikidata and Commons. Review the JSON diff before replacing the database. The reader, search and export require no live Wikimedia calls.

## Identity and review

Full TEI identifiers connect characters across plays. Keep the suffix. Falstaff_1H4 has three appearances. Henry V mentions him without casting him. Groups and silent participants are included. Shared speeches credit each named participant once. Unattributed speeches keep their words with an UNATTRIBUTED cue. The work total counts dialogue only once.

Wikidata supplies enrichment. A common QID alone never merges two characters. FolgerRoles applies these checked corrections only when the source ID and original QID both match.

| Source role | Supplied | Applied | Reason |
|---|---|---|---|
| Romeo_Rom | Q15829750 | [Q673361](https://www.wikidata.org/wiki/Q673361) | The original identifies Prince Escalus. |
| Bianca_Oth | Q5371628 | [Q4902480](https://www.wikidata.org/wiki/Q4902480) | The original identifies Emilia. |

Five other shared QIDs remain under review in reviewQids. They may describe historical people appearing under different titles. Their profiles are withheld. In Henry VIII the source repeats a long ensemble description for SERVANTS.X.1_H8 and SERVANTS.LARDER.1_H8. The directory uses short servant labels for those IDs. The Comedy of Errors has no individual character QIDs in this snapshot. Its work ID is [Q506505](https://www.wikidata.org/wiki/Q506505).

## Staging and Scriptado

[survos/tei](https://github.com/survos/tei) maps the TEI body through [survos/xml-mapper](https://github.com/survos/xml-mapper). Harvest uses the TEI transcript reader independently. Slugline uses the same mapper for Lantern. Header and cast metadata use namespace-aware XPath. Bardado owns the conversion to Lantern, counts and identity corrections.

The script and catalog endpoints use the same work ID as MCP get_staging. Omit scene for the whole play or pass a two-digit Lantern scene such as 01. Each event carries the TEI direction ID, Lantern scene and shot, cue type, participants, text and resulting explicit stage presence. A mixed direction can yield multiple events on the same shot. A direction within dialogue splits the Lantern line at the cue. This does not increase the speech count. “Within” maps to offscreen speech. Presence is reconstructed from explicit entrances and exits. It is not a camera or movement plan.

RPH checks both SHA-256 digests against the downloaded XML before creating a draft. Run `php bin/console bard:import comedyerrors bard-comedyerrors-folger` in RPH against the matching BARD_URL. The shot catalog preserves source metadata, while the Lantern file owns editable words and action. Existing drafts are never replaced.

## Casting breakdowns

`resources/casting.json` contains optional editorial suggestions keyed by work and
full TEI person ID. Keep these outside the generated identity snapshot. Each
`get_staging` response can carry a `casting` object with a production, source URL
and roles. Resolve a solo cue through `roles[cue][0]` before looking it up in
`casting.roles`. Twin links refer to another TEI ID in the same play.

- `playingAge` is the inclusive range advertised by the linked production.
  Mercury Theatre's twenties and thirties span 20–39.
- `speeches` identifies relevant passages in the pinned TEI at staging.source.
  Dialogue includes jokes and unreliable witnesses.
- `description` and `look` are Bardado interpretations. Andrew's lanky build
  and Maria's short stature are casting choices. Neither measurements nor
  HumGen settings belong in the scholarly role record.

The pinned Comedy of Errors has a work link (Q506505) and no person-level
Wikidata links. A check of P674, incoming P1441 and name searches for the
twins found no verified matches. Keep the TEI IDs distinct. Revisit when
Wikidata or ShakeDraCor gains coverage. A role in an audition notice is
insufficient evidence for a QID.
