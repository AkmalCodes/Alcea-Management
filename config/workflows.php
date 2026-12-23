<?php

// The rules live in workflows.json so the demo's JavaScript engine can read the very same file.
return json_decode(file_get_contents(__DIR__.'/workflows.json'), true, 512, JSON_THROW_ON_ERROR);
