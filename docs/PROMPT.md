# Kickoff prompt

Paste everything below the line into your coding agent, from the root of this folder.

---

You are helping me build "familieframe": a battery-powered 13.3" six-colour e-ink display for my family, driven by a Laravel server on my NAS. This folder is the handoff from the design phase and will become a monorepo with the server and the firmware.

Read these first, completely:

1. `docs/BRIEF.md`: hardware, decisions, the device/server contract, the design rules, the widget and date-card lists, and the open risks.
2. `design/png/*.png`: look at all seven images.
3. `design/boards/*.html`: the markup and CSS behind those images. They are the visual source of truth.
4. `firmware/src/main.cpp` and `firmware/platformio.ini`: a firmware starter that has only been syntax-checked.

## Phase 0: grill the plan. Write no code yet.

The brief was written by the people who made the design, so assume it contains mistakes and unexamined assumptions. Your first job is to find them.

- Challenge the decisions in the brief. Where you think one is wrong or risky, say so and say what you would do instead.
- Then interview me. Ask one topic at a time, wait for my answer, and go deeper where my answer is vague. Do not ask what the brief already answers.
- Cover at least: repository layout; how the frame is rendered (headless Chrome via Browsershot, or something lighter); how text and UI stay on pure inks while only the photo is dithered; the dithering algorithm and palette; where data comes from and how it is cached (calendar feeds, weather, photos, Bring!); how the schedule and `X-Sleep-Seconds` are computed; the widget provider interface and scoring; the date-card rule engine; how I preview and test without the hardware; Docker on the NAS; how the firmware gets its Wi-Fi credentials and how I update it; what happens when the server or the Wi-Fi is down; and how we find out early whether the three-month battery target is realistic.
- Treat everything marked "(unverified)" in the brief as a question to resolve or a test to plan.

When we have covered everything, write two documents and stop:

- `docs/ARCHITECTURE.md`: the decisions we made and why, including the ones where we overruled the brief.
- `docs/PLAN.md`: milestones in order. Each milestone ends in something I can see or test, and the first one must not need the hardware.

Wait for my approval of both before writing any code.

## After approval

- Monorepo layout: `server/` (Laravel), `firmware/` (PlatformIO), `design/` (reference only, never edited), `docs/`.
- Work one milestone at a time and show me the result before starting the next.
- The first milestone should end with a browser preview of the frame with fake data that matches `design/png` closely, plus the same frame converted to the six inks, so we can judge the colours.
- Port the design faithfully. If the six inks force a change to the design, show me the options instead of deciding silently.
- Tests for anything with rules: frame packing, the schedule, widget scoring, date-card precedence.
- I am an experienced Laravel and PHP developer and have never written firmware. Skip Laravel basics; explain firmware decisions properly.
- All text on the display is Dutch. Code, comments and docs are English.
