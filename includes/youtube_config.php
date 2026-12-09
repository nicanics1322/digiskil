<?php
// YouTube Data API v3 key (used to check lesson videos and fetch their title, thumbnail and duration).
//
// How to get one (free):
//   1. Go to https://console.cloud.google.com/ and create a project (or pick one).
//   2. APIs & Services > Library > search "YouTube Data API v3" > Enable.
//   3. APIs & Services > Credentials > Create credentials > API key.
//   4. (Recommended) Edit the key > API restrictions > "Restrict key" > YouTube Data API v3.
//   5. Paste the key below. Do NOT share it or commit it to GitHub.
//
// Each video check costs 1 quota unit; the free daily quota is 10,000 units, and results are cached
// for 7 days, so normal use stays far below it. Leave it empty to turn the check off: lessons still
// save and play normally, they just are not verified.
define('YOUTUBE_API_KEY', 'AIzaSyC5ZTzLz30WooW78A-nVkeA3CDoVn5J-AA');