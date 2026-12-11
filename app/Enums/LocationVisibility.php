<?php

namespace App\Enums;

enum LocationVisibility: string
{
    case WithClue = 'with_clue';
    case OnRequest = 'on_request'; // runner pays points to reveal a checkpoint's location
    case Never = 'never';          // runners never see coordinates: the clue is all they get
}
