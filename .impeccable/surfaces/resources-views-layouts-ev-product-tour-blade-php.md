---
version: 1
slug: "resources-views-layouts-ev-product-tour-blade-php"
primary_target: "resources/views/layouts/ev/product-tour.blade.php"
related_targets: []
---

# EV Charge ID Product-Tour Surface

## Scope and mode
Persuade surface for the public Laravel homepage at `ev.sagansa.id`. The visitor is an Indonesian EV owner deciding whether EV Charge ID is useful enough to download. The surface replaces the public map-first homepage and keeps the product truth of the mobile app without exposing the web map.

## Audience, job, action, proof, constraints
The visitor wants a quick, credible understanding of what the app does. They must understand the product, see real app evidence, and download the app. Proof is provided by `IMG_6805.png` (Trip Planner), `IMG_6808.png` and `IMG_6809.png` (Charging Session and analytics), and `IMG_6811.png` (My EV / Cockpit with SOH). The page must remain light, responsive, accessible, fast, and compatible with the existing Laravel download modal. No Leaflet, public map, new animation dependency, or invented product claim is allowed.

## Direction contract

### THESIS
Treat the homepage as an evidence atlas, not a generic feature grid: real application screens are the argument, and every section leads back to a concrete product proof.

### OWN-WORLD
Use a light slate/blue field for the public reading surface, with teal and emerald accents. Dark cockpit panels, tonal borders, and device frames bridge the website to the mobile application's Obsidian Cockpit without turning the entire page into a dark dashboard.

### STORY
The visitor sees three real screens first, recognizes the four core jobs (plan, record, understand, diagnose), then follows focused sections for Trip Planner, Charging Session + analytics, My EV + SOH, and OBD/education before downloading the app.

### FIRST VIEWPORT
A proof-led headline and three labeled feature rows occupy the left of a 1440px desktop viewport. A layered stack of three framed phone screenshots occupies the right: IMG_6805, IMG_6808, and IMG_6811. The primary Download action is visible in the navbar and hero; the section below begins as feature proof rather than another generic hero.

### FORM
Evidence Atlas, rank 1 grounded candidate (dealt third in the surface hand); seed:47ca1c421acd6016. The signature interaction is the annotated device stack entering with a restrained staggered reveal and remaining readable as a static evidence board when motion is reduced.

### FINISH
unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance

## Unresolved decisions
The exact OBD/education screenshot subset can be selected during implementation from the existing review assets. The four owner-mapped screenshots and the public route behavior are not open decisions.
