<?php

declare(strict_types=1);

namespace Otaqq\ChunkedImport;

enum Phase: string
{
    /** Checking rows; position = rows checked */
    case Checking = 'checking';

    /** Every row passed; waiting for Runner::start() */
    case Checked = 'checked';

    /** Saving rows; position = rows saved */
    case Saving = 'saving';

    case Saved = 'saved';

    /** Stopped by errors. Rows in counts are already saved */
    case Failed = 'failed';
}
