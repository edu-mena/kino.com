<?php

return [

    /*
    | Recomprimir os vídeos com ffmpeg (ProcessUploadedVideoJob). `true` no
    | Fly, onde a imagem Docker traz o ffmpeg. `false` na Hostinger, que não
    | o tem: só se aceita MP4 até 20 MB, publicado tal como vem e sem capa
    | (ver App\Support\VideoUploads).
    */
    'video_transcode' => (bool) env('VIDEO_TRANSCODE', true),

];
