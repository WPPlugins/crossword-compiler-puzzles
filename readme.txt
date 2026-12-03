=== Crossword Compiler Puzzles ===
Contributors: wordwebsoftware
Donate link: https://www.wordwebsoftware.com/
Tags: puzzle,crossword,sudoku,wordsearch
Requires at least: 6.3
Tested up to: 7.2
Stable tag: 14.8
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Insert a crossword puzzle, sudoku or word search from content made by Crossword Compiler

== Description ==

Simple upload of interactive puzzles exported by Crossword Compiler, or conversion of puzzles already posted to the
https://crossword.info website.

== Installation ==

Install the plugin as normal, and activate it. Then when you make a post or page, click the crossword icon in the visual editor
to insert a puzzle (in WordPress 5 and higher, insert a crossword block). You can chose either to import a html and js file exported by Crossword Compiler (version 9+), or import the
puzzle from a page that already exists on crossword.info.

By default the applet files are served from a web service. To put the applet files on your server use the version of the
plugin from https://www.crossword-compiler.com/wordpress.html.
Subsequent automatic updates will continue to use the latest version of the applet files after you have used this once.

== Frequently Asked Questions ==

= How do I make the puzzles? =

You need to use the Crossword Compiler program, available from https://www.crossword-compiler.com. It includes a licence to use
exported puzzles on one web site.


== Screenshots ==

1. Insert shortcode into pages and posts in a few clicks. The [crossword] shortcode is used for the puzzle you upload.
2. The puzzle is displayed in your post
3. In WordPress 5 and higher add a crossword block to insert the puzzle

== Changelog ==

= 14.8 =
* The applet no longer requires raphael.js. raphael.js is now only loaded for sites whose locally cached applet copy hasn't been refreshed since this update; it's dropped automatically once that happens (on the next puzzle save).

= 14.7 =
* WordPress 7.0 editor fixes: block toolbar (settings/align) restored, puzzle preview can be test-played, Delete works, and the preview iframe now sizes to the puzzle once it finishes drawing.
  Fix: crossword puzzles saved by older versions (where the block had no wrapper class) no longer show as an "invalid block" when editing the post in WordPress 7.0.

= 14.6 =
* WordPress 7.0 iframe editor compatibility: block now uses API v3 and WP component Modal.

= 14.5 =
* Security tweaks and WP6.9 update

= 14.4 =
* More versatile web upload

= 14.3 =
* Security fixes and error reporting

= 14.1 =
* Responsive layout with latest applet and support for wide width

= 13.3 =
* Some changes to ensure https on https site

= 13.2 =
* Auto-scale word searches to fit (using latest applet)

= 13.1 =
* Compatibility updates

= 13.0 =
* Preview of puzzle in Edit
* Crossword Compiler 11 ready
* Latest WordPress support

= 3.3 =
* Fix for WordPress 5.3

= 3.2 =
* Fix for WordPress 5.1

= 3.1 =
* Fix for old php versions and other plugin compatibility

= 3.0 =
* Support for crossword block in WordPress 5 with Gutenberg blocks. Compatibility fixes.

= 2.0 =
* Fixes for latest WordPress/Php changes

= 1.9 =
* Tested on 4.9.1
* Updated some links to https

= 1.8 =
* Tested 4.2.2

= 1.6 =
* Stable version

= 1.11 =
* Fix for WordPress 3.9 dialog
