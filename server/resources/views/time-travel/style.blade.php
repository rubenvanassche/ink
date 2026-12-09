{{-- The look of the time travel sheets around the frame's own widgets, in the colours of the preview site. --}}
<style>
    html, body.time-travel-sheet { background: #E9E6DF; }
    body.time-travel-sheet { overflow: visible; margin: 0; color: #1F1D1A; font: 15px/1.45 system-ui, -apple-system, sans-serif; }
    body.time-travel-sheet > h2 { margin: 44px 0 4px; font-size: 19px; }
    body.time-travel-sheet > h3 { margin: 24px 0 4px; font-size: 15px; }
    body.time-travel-sheet > .lead { margin: 0 0 12px; max-width: 780px; color: #6B665E; font-size: 14px; }
    body.time-travel-sheet > .note { max-width: 1200px; padding: 8px 12px; border: 1px solid #E5D27A; border-radius: 6px; background: #FFF8D6; }

    .verdict { min-width: 0; }
    .verdict .head { display: flex; justify-content: space-between; align-items: baseline; gap: 8px; font-weight: 650; }
    .verdict .score { font-variant-numeric: tabular-nums; white-space: nowrap; }
    .verdict .score small { font-size: 12px; font-weight: 600; color: #6B665E; }
    .verdict p { margin: 6px 0 0; color: #4A463F; font-size: 13px; line-height: 1.4; }

    /* A score from 0 to 100: black for the score, striped for the stability bonus, the red line for the lowest total in the band. */
    .meter { position: relative; height: 6px; margin-top: 7px; background: #D6D1C6; border-radius: 3px; }
    .meter > span { position: absolute; top: 0; bottom: 0; }
    .meter .points { left: 0; background: #1F1D1A; border-radius: 3px 0 0 3px; }
    .meter .bonus { background: repeating-linear-gradient(135deg, #1F1D1A 0 2px, #D6D1C6 2px 4px); }
    .meter .cut { top: -5px; bottom: -5px; width: 2px; margin-left: -1px; background: #B8372D; }
    .lost .meter .points { background: #6B665E; }

    .cards { display: grid; grid-template-columns: repeat(auto-fill, 212px); gap: 28px 16px; padding: 2px 1px 8px; }
    .card { color: var(--ink); font-family: 'Nunito Sans', sans-serif; font-weight: 600; }
    .card > .w { height: 196px; }
    .card > .wd { width: 200px; }
    .card .verdict { font-family: system-ui, -apple-system, sans-serif; font-weight: 400; color: #1F1D1A; }
    .card .verdict { margin-top: 10px; }
    .ghost > .w { height: auto; padding-bottom: 14px; background: transparent; border-style: dashed; border-color: #A39D92; color: #8E877A; }
    .ghost > .w .wv2 { display: none; }
</style>
