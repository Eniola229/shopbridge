<?php

/* Priced around Gemini usage cost. Admin can edit after seeding. */
return [
    ['name' => 'Starter', 'monthly' => 1200, 'discount' => 17, 'badge' => null, 'description' => 'For a single shop getting started.', 'items' => ['1 store', '2 team members', '100 products', '2 connected channels', '250 AI conversations a month', '20 AI images a month', '16 video seconds a month', '2 GB storage']],
    ['name' => 'Growth', 'monthly' => 3500, 'discount' => 17, 'badge' => 'Popular', 'description' => 'For a growing business.', 'items' => ['2 stores', '5 team members', '1,000 products', '4 connected channels', '900 AI conversations a month', '80 AI images a month', '60 video seconds a month', '10 GB storage', 'Automation, campaigns and loyalty', 'AI business manager']],
    ['name' => 'Business', 'monthly' => 7900, 'discount' => 17, 'badge' => null, 'description' => 'For busy teams with several stores.', 'items' => ['5 stores', '12 team members', '5,000 products', 'All channels', '2,200 AI conversations a month', '200 AI images a month', '150 video seconds a month', '30 GB storage', 'Everything in Growth', 'Custom domain']],
    ['name' => 'Scale', 'monthly' => 19900, 'discount' => 17, 'badge' => null, 'description' => 'For chains and high-volume sellers.', 'items' => ['15 stores', '30 team members', '25,000 products', 'All channels', '6,000 AI conversations a month', '500 AI images a month', '400 video seconds a month', '100 GB storage', 'Everything in Business']],
];
