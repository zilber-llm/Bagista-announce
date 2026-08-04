<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Announcement attribute
    |--------------------------------------------------------------------------
    |
    | The boolean product attribute that flags a product as an announcement
    | ("coming soon"). It is created automatically by the package migration
    | and mirrors the group placement of Bagisto's own "featured" attribute.
    |
    */
    'attribute_code' => 'coming_soon',

    /*
    |--------------------------------------------------------------------------
    | Sending batch size
    |--------------------------------------------------------------------------
    |
    | Recipients are processed in chunks of this size when a campaign runs.
    |
    */
    'chunk_size' => 50,

];
