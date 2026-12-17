# Bard’s default company

Open [the gallery](https://bard.wip/themes/default) to see the cast and play introductions. Follow a portrait to open the character profile. Roles outside this initial company use a text introduction and browser speech where supported.

Bard owns the reusable assets in `resources/themes/default/`. Each role in `theme.json` uses a Folger ID. Keep its costume, props, portrait, introduction and voice in the theme. The same character can have a different look in a production without changing the library or the dialogue. Approving an image in the production studio does not replace the library portrait.

The gallery labels the recording engine. All 16 introductions use VoiceStudio OmniVoice. The separate VoiceStudio samples for Maria, Andrew, Viola and Malvolio demonstrate their default voices. From the sibling RPH checkout, run `bin/console bard:theme:intros` to generate VoiceStudio introductions when the broker is available. Add `--wait` to wait for capacity. The command reuses clips by text, voice settings and reference audio, then updates the manifest and refreshes RPH. It does not generate dialogue.

Bard exposes the manifest with asset hashes at `/themes/default/theme.json`. From RPH, run `bin/console bard:theme:sync` to refresh the local copy without generating media. Open `/bard/themes/default` on RPH to browse the cached company even when Bard is offline.

## Dialogue

Run `bin/console bard:theme:lines` in Bard after changing the default cast, voices or Folger edition. The resulting `resources/themes/default/lines.json` includes the exact synthesis settings, reference sample hashes, a column list and ordered dialogue rows. Verse uses Folger line IDs. Prose uses the speech segment and ordered part number. Long passages split at punctuation or whitespace. Stage directions stay silent. A repeated request with the same character, text and voice has one code.

The default company currently covers 4,172 dialogue entries in three plays, split into 4,232 parts and 4,223 unique recordings. In development, choose **Listen to dialogue** on a cast profile. The player requests one MP3 from RPH when played. The index includes pending lines, so a missing recording can be retried as the batch advances.

Bard submits this index to the M6 audio queue in rotation across roles. VoiceStudio renders on the Omen and the M6 stores the MP3s on the office OWC. See `docs/bard-voices.md` in RPH for the storage layout and restart procedure.

## Published media

In RPH run `bin/console bard:office:publish company` after changing the theme. The command reads each local derivative, publishes it through Flysystem to the office OWC and verifies the SHA-256 of the stored bytes. Commit the generated `resources/themes/default/published.json` in Bard alongside the corresponding theme. Production resolves only entries in this map through Scriptado’s public media route. A clean checkout can read the manifest and play the published assets without local binaries. Development prefers source files when present. The earlier local-only restriction on dialogue playback no longer applies. Pending recordings remain unavailable until their queue jobs finish.
