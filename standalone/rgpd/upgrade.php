<?php
/**
 * Run by competplus-store after each install or update ($cpsFromVersion, $cpsToVersion).
 * Data: Compet+'s own rows, ModulesParameters "CompetPlusPrivacy" / "gdpr.optout.<EnId>" per
 * competition. The module never converts them in bulk: a legacy row ("optout.<EnId>") is replaced
 * only when its archer is changed here, as Compet+ does.
 */
