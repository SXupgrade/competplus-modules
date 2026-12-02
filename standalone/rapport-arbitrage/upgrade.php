<?php
/**
 * Run by competplus-store after each install or update ($cpsFromVersion, $cpsToVersion): puts the
 * FFTA questions of this version in Ianseo's FinalReportQ. The answers (FinalReportA) are kept.
 * The screen does the same on its first opening, for a module copied by hand.
 */
require_once __DIR__ . '/lib/rapport.php';
rar_install_questions(true);
