<?php

return [
    // XLSX is an offline, memory-bounded campaign record, not a database dump.
    // Increase only after profiling the worker's PHP memory limit.
    'max_cells' => (int) env('CONTRIBUTION_BACKUP_MAX_CELLS', 250000),
];
