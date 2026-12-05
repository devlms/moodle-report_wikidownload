# Wiki download (report_wikidownload)

[![CI](https://github.com/devlms/moodle-report_wikidownload/actions/workflows/ci.yml/badge.svg)](https://github.com/devlms/moodle-report_wikidownload/actions/workflows/ci.yml)

Download a whole Moodle wiki as one zip you can open without Moodle: every page as a web page with its images, a contents page, and all pages in one file to print or save as PDF.

Moodle 1.9 could export a wiki to HTML; the wiki rewritten for 2.0 cannot. Teachers have asked for it back in [MDL-24439](https://moodle.atlassian.net/browse/MDL-24439) since 2010 (65 votes, 52 watchers). In 2023 it went to the Moodle Users Association, and the comments list the reasons: a hospital keeps its documentation in a wiki and copies pages into Word for an outside backup, another uses wikis for assessment and needs student work out for grade moderation by partner institutions, and teachers want to keep a wiki after the course. The plugin we found for it, `local_wikiexport`, was last released in May 2023 for Moodle 3.11 and is not listed for 4.x or 5.x.

## What the zip holds

```
Wetland field guide.zip
  index.html        contents: the first page, then the rest by title
  all-pages.html    every page in one file, for printing or saving as PDF
  Home.html         one web page per wiki page
  Herons.html
  files/heron.png   images and files attached to the wiki
```

- Links between pages point at the page files (in all-pages.html, at the page further down). Links to pages nobody has written yet become plain text.
- Images work offline. All three wiki formats are handled: HTML, Creole and NWiki.
- The wiki's table of contents is kept on each page; "[edit]" links are left out.
- Group wikis and individual wikis get a folder each ("Group A", "Benali Amira") and a top contents page. Wikis of students who have left the course are included.
- For individual wikis there is a second button, **Download without student names**: folders become "Student 1", "Student 2". Names written inside the pages stay.

## Who can use it

Open the wiki, then **More > Download wiki**. You need `report/wikidownload:view` (teachers, editing teachers and managers by default) and `mod/wiki:viewpage`. The zip holds exactly the wikis the person could open in Moodle: the plugin asks the wiki itself (`wiki_user_can_view()`) for each group or student wiki. If you give students the capability, each gets only what the wiki shows them. Each download is logged ("Wiki downloaded").

Downloading writes nothing to the wiki: pages are rendered the way its printer-friendly view does it, without updating its cache.

## What it does not do (0.1)

- No PDF file: open all-pages.html and print or save as PDF from the browser.
- No page history, comments or tags. No import.
- The zip is built when you click, on the web server.

## Install

Copy the folder to `report/wikidownload` (on Moodle 5.1 and later: `public/report/wikidownload`), then visit Site administration > Notifications. Moodle 4.5 to 5.3.

## Tests

PHPUnit (16 tests: the three wiki formats with an image and a link, missing pages, edit links, the all-pages file, unsafe and duplicate page names, individual wikis with and without names, a student who left, what a student may see, separate groups, empty wikis, no writes to the wiki, the zip itself, the log event) and Behat (5 scenarios with an axe accessibility check). CI runs Moodle 4.5 to 5.3 on PostgreSQL and MariaDB.

## Sponsors

<!-- sponsors:start -->
No sponsors yet. [Sponsor this plugin](https://devlms.com/sponsors/?plugin=report_wikidownload): your name or logo, with a link to your site, goes here and on [devlms.com/sponsors](https://devlms.com/sponsors/).
<!-- sponsors:end -->

## License

GNU GPL v3 or later. Built by [DevLMS](https://devlms.com).
