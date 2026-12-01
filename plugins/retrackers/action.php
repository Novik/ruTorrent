<?php

require_once('retrackers.php');

$failure = RetrackersSuppression::save();
// What the profile holds, which a refused form left as it was.
CachedEcho::send(rRetrackers::load()->get() . RetrackersSuppression::notice($failure), "application/javascript");
