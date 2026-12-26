# Shakespeare in Bits — teardown

Explored 2026-12-17 on a trial login (Hamlet, Act 1 Scene 1). URL: https://shakespeareinbits.com

## What it is

- Animated, voiced versions of whole plays, synced to the full text, with study notes. It's aimed at schools and students.
- Plays: Romeo & Juliet, Macbeth, A Midsummer Night's Dream, Hamlet, Julius Caesar. The first three also have **Quizzes** and a **Play Text** view.
- Trial accounts get selected scenes. A paid subscription unlocks everything. Access is enforced per keypage: `requireslogin` vs `requirespaidsub`.

## Information architecture

Each play has four top tabs: **Play · Scenes · Cast · Analysis**.

### Play (the core viewer)
- Two panes. On the left is the video player with burned-in-style subtitles (speaker name plus the line), a **Subtitles** toggle and an **Auto-Advance** toggle.
- Above the video is a segmented strip (1…10). Each scene is split into ~10 numbered **sections** (they call them "keypages"). Each section has its own URL: `/plays/hamlet/A001_S001_SX003/`.
- On the right are tabs: **Text · Notes · Summary**.
  - **Text**: the full script for the current section. It shows speaker names (linked to Cast), stage directions in italics and line numbers every 5. The line playing now is highlighted in orange, karaoke-style.
  - Inline annotation badges sit beside lines: **T** = Theme, **M** = Misc, plus history (and probably L = language). Clicking a badge opens a popover note.
  - **Notes**: the "Section Notes" commentary for this section.
  - **Summary**: "What happens in this scene", which is the full scene synopsis.
- Prev/next scene arrows sit at the scene title ("Act 1 - Scene 1").

### Scenes
- Grid of scene cards grouped by act. Each card has a B&W illustrated thumbnail, a title and a one-line **alliterative tagline** ("A grim ghost appears to the flabbergasted guards."). It's a nice touch.
- Long scenes are split: "Act 2 - Scene 2 - Part 1 / Part 2".
- Locked scenes are greyed out.

### Cast
- Characters are grouped by faction: Danish Court, Danish Courtiers, Norwegians, Danish Officers, Other.
- Group cards cover minor roles ("Rosencrantz and Guildenstern", "Gravediggers", "Other Bit Parts"). Speaker links in the script point to these group slugs, so FRANCISCO → `cast/DANISH_OFFICERS`.
- The detail pane has a full-body character art PNG, **Main Characteristics** (5 adjectives: "Volatile, Witty, Perceptive, Intellectual, Brooding"), **Associates** (links), and a long essay-style bio.
- "View Relationship Map" is a single static image (`charmap.png`).

### Analysis ("supp" pages)
- Left nav, Texts and Analysis section: Plot Summary, Themes, Imagery, Language, Quotes, About Shakespeare.
- Info and Credits section: Credits – Product, Credits – Audio, Legal and Copyright.
- URL: `/plays/hamlet/supp/plot/`

## Tech stack (observed)

- **Astro** site (`/_astro/*.js`) with React islands: `PlayViewerWithAuth`, `ScenesPage`, `CastPage`, `SuppPage`, `PlayNav`, `PlayTopBar`, `NoSubBanner`, `AuthContext`. Font is Inter, with Font Awesome icons.
- **No JSON API calls.** All section data is serialized into the island's `props` (~69 KB per section page). Effectively it's a static site plus an auth check.
- **Animation is pre-rendered video**, one MP4 per section:
  `https://downloads.shakespeareinbits.com/media/vidcontent/hamlet/h264/A001_S001_SX003.ipad.mp4`
  It's 520×390 (4:3, a legacy iPad-app asset), ~60 s per section, served with HTTP range requests (206). There are no `<track>`/VTT files. Subtitles and highlighting are driven by the timing data below.
- Images:
  - `/images/scenethumbnails/{play}/A001_S001.png`
  - `/images/chars/{play}/thumbnails/HAMLET.png`
  - `/images/chars/{play}/full/HAMLET.png`
  - `/images/chars/{play}/charmap.png`
- This looks like a port of their older iPad app. The content is clearly from a CMS-style export, with stable IDs throughout.

## Content model (from the props payload) — the part worth stealing

IDs are hierarchical and zero-padded: `A001_S001` (scene) → `A001_S001_SX003` (section/keypage) → `A001_S001_SX003_01` (scene unit).

```text
manifest
  firstKeypageId, firstCharId
  freeScenes[]            {sceneId, sceneName, actName, synopsis, location,
                           thumbnailDesc, nameOverride, indexOverride, access}
  acts{1..5}.scenes[]

keypage                    (one ~60s video section)
  keypageId, sceneId, actName, sceneName, location
  prev/nextKeypageId (+Access), prev/nextSceneKeypageId (+Access)
  sectionPosition, numSections, sceneKpIndex[]
  notes[]                  section commentary
  synopsis[]               scene summary
  access
  sceneUnits[]
    sceneUnitCode          A001_S001_SX003_01
    type                   "speech" | "stagedir"
    vidIn, vidOut          seconds into this section's MP4 (null for stagedir)
    speaker                "BERNARDO"
    speakerContinues       bool
    speakerLink            cast slug, e.g. "DANISH_OFFICERS"
    lineWraps[]
      notes {type, text}   type ∈ theme | history | misc | (language?)
      lines[]
        lineNumber         Folger-style running line no. (null for stagedir)
        chunks[] {id, type, text, alt}   (inline glossary/alt-text hooks; empty in sample)
```

Key takeaways:
1. **Speech unit = timing atom.** Each speech has `vidIn`/`vidOut` against its section video, and that one pair drives the subtitle overlay, the text highlight and click-to-seek. It's simpler than per-line timing and good enough.
2. **Annotations attach to a group of lines** (`lineWraps`), not single words. They're rendered as a bracket plus a badge in the margin, which is a clean UI pattern.
3. **Chunks** inside lines leave room for word-level glossary or modern-English `alt` text without changing the schema.
4. **Speaker → cast group** indirection (`speakerLink`) lets minor roles share one bio page.
5. **Sections of about 60 seconds** give short URLs you can bookmark and share, a progress strip, and cheap video files.

## Design notes

- Calm, white UI. There's a single orange accent for the active tab, current line and selected cast card.
- Line numbers are light grey every 5 lines, speaker names are blue caps, and stage directions are grey italics.
- The illustrated, cel-shaded character style is consistent across the video, the cast art and the scene thumbnails.
- Weak spots: the 4:3 low-res video looks dated, there are no word-level timings, the relationship map is a static image, and the payload is heavy per page.


## For Bardado

SiB covers 5 plays and Bardado covers 37 from Folger TEI, so we already have the text, line numbers, speakers and cast. What SiB adds on top is the reader shell. Borrowable pieces:

- **Reader layout.** A two-pane play view with tabs for **Text · Notes · Summary**. The Text pane shows Folger line numbers every 5, blue speaker caps linked to the character page and grey italic stage directions. Our TEI already has all of this.
- **Section URLs.** Pages are `/plays/{play}/A001_S001_SX003`, with a progress strip of ~10 sections per scene. That's a small, linkable unit below the scene. It also helps with the five scenes too long to embed (Hamlet 2.2 is one), since SiB splits long scenes into "Part 1/Part 2".
- **Margin annotations.** Notes attach to a group of lines and are typed (theme, history, misc, probably language), shown as a bracket plus a letter badge. This is a good schema for BardChat answers or Wikipedia snippets pinned to passages.
- **Scene cards.** An illustrated thumbnail and a one-line alliterative tagline per scene. Taglines are cheap to generate for 945 scenes and make the scene index scannable.
- **Character pages.** Faction groups (Danish Court, Norwegians…), five "Main Characteristics" adjectives, Associates links and a long bio. Group pages for bit parts ("Danish Officers", "Gravediggers") are how they handle the long tail. Our per-character counts could sit in that same panel (lines, words, speeches from `rank_cast`).
- **Relationship map.** Theirs is a static PNG, and we can do it as a real graph.
- **Analysis menu.** Plot Summary, Themes, Imagery, Language, Quotes, About. This is a natural slot for BardChat and the Wikipedia introductions.

## General ideas

- Use the same act/scene/section/unit ID scheme for our own scripts, so every line is addressable.
- Generate the timing from TTS or forced alignment instead of hand-cutting. That gives word-level timing, which they don't have.
- Make the character map an interactive graph built from `associates` data.
- Render the animation from data (rigged characters plus script), not baked MP4s, so the text, voice and visuals stay in sync and can be edited.
- Use alliterative one-line scene taglines as a house style.
