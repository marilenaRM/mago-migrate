<?php

namespace App;

class Service
{
    public function run(array $items): int
    {
        if(sizeof($items)>1){
            var_dump($items);
        }
        eval('$items = [];');

        return sizeof($items) . '1';
    }
}
