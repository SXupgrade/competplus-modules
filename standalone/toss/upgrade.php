<?php
/**
 * Run by competplus-store after each install or update, inside Ianseo, with
 * $cpsFromVersion (null on first install) and $cpsToVersion.
 *
 * 0.1.x (inside ffta-modules) kept its history in the browser
 * (localStorage "ffta.toss.history.v1"): nothing to convert server side.
 * The JSON format of ModulesParameters 'history' is {"v":1,…} since 0.2.0;
 * a future format change converts it here.
 */
