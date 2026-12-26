<?php

/* All words on the public pages. No invented numbers or reviews. */
return [
    'hero' => [
        'chip' => 'Sell where your customers chat',
        'title' => 'Turn your chats into sales',
        'em' => 'into sales',
        'sub' => 'Connect your WhatsApp, Instagram, Messenger and X. Your AI sales assistant answers customers, recommends products, takes orders and sends payment links, all managed from one dashboard.',
        'prompt' => 'Example: I sell handmade bags and most customers message me to order',
        'cta' => 'Start selling',
        'pip' => 'Start here!',
        'promises' => ['Guided setup', 'Step-by-step products', 'Your own payment accounts'],
        'ideas' => [
            ['I sell clothes', 'I sell clothes and customers message me to order'],
            ['I bake', 'I bake cakes and take orders through chat'],
            ['I sell beauty products', 'I sell beauty products online'],
            ['I sell gadgets', 'I sell phones and accessories'],
        ],
        'examples' => [
            'Example: I sell handmade bags and most customers message me to order',
            'Example: I bake cakes and I want orders to be easy',
            'Example: I sell phone accessories and ship worldwide',
        ],
    ],
    'simple' => 'Shopbridge is built to help you <mark>answer customers</mark>, <mark>take orders</mark> and <mark>get paid</mark> from one place.',
    'audience' => ['Fashion sellers', 'Bakers and cooks', 'Beauty brands', 'Gadget shops', 'Creators', 'Craft makers', 'Grocers', 'Wholesalers'],
    'how' => [
        ['Tell us about your business', 'Answer a few guided questions in plain words.'],
        ['Add your products', 'Name, photos, price and options, one step at a time.'],
        ['Connect your channels', 'Link the places where your customers message you.'],
        ['Sell in conversations', 'Your assistant answers, and you can take over at any time.'],
    ],
    'panels' => [
        ['slug' => 'ai-sales-agent', 'tint' => 1, 'tab' => 'Answer', 'title' => 'An assistant that knows your shop', 'lead' => 'It answers from your own products, prices and policies.', 'cards' => [['No made-up prices', 'Prices and stock are read from your records.'], ['You set the limits', 'It does only what you allow.'], ['Hand over any time', 'A person can take over a conversation.']]],
        ['slug' => 'inbox', 'tint' => 2, 'tab' => 'Reply', 'title' => 'One inbox for your channels', 'lead' => 'WhatsApp, Instagram, Messenger and X messages in one place.', 'cards' => [['Full history', 'See what each customer asked before.'], ['Team replies', 'Assign conversations to the right person.'], ['Linked orders', 'Orders sit next to the chat.']]],
        ['slug' => 'store', 'tint' => 3, 'tab' => 'Sell', 'title' => 'Products and orders, tidy', 'lead' => 'Add what you sell without a messy form.', 'cards' => [['Step-by-step products', 'Basics, photos, price, options, then check.'], ['Stock tracking', 'Know what is running low.'], ['Clear orders', 'Follow each order from payment to delivery.']]],
        ['slug' => 'ai-studio', 'tint' => 1, 'tab' => 'Promote', 'title' => 'Make your promotions with AI', 'lead' => 'Product pictures, flyers and short videos from a chat.', 'cards' => [['Images', 'Backgrounds, mockups and social graphics.'], ['Videos', 'Short product videos, scene by scene.'], ['Captions', 'Ready-to-post words for your products.']]],
    ],
    'faq' => [
        ['What is Shopbridge?', 'A platform that helps a business set up its shop and sell through customer conversations.'],
        ['Do I need to know how to code?', 'No. You fill in simple steps and answer questions.'],
        ['Who receives the money when a customer pays?', 'You do, through your own payment account where the provider supports it.'],
        ['Can a person take over from the assistant?', 'Yes. That is part of the design of the inbox.'],
    ],
    'features' => [
        'ai-setup' => ['chip' => 'AI setup assistant', 'title' => 'Set up by chatting', 'intro' => 'Explain your business and the assistant fills in the settings, asking you before anything affects money or customers.', 'benefits' => [['Guided', 'You always see what comes next.'], ['Resumable', 'Stop and continue later.'], ['Editable', 'Change anything by hand.']], 'bullets' => ['Business details', 'Products and categories', 'Payments and delivery', 'Assistant personality']],
        'ai-sales-agent' => ['chip' => 'AI sales agent', 'title' => 'Help that turns chats into orders', 'intro' => 'The assistant answers product and policy questions and helps customers buy.', 'benefits' => [['Grounded answers', 'It reads from your records.'], ['Permissions', 'You decide what it may do.'], ['Human handover', 'Take over whenever you like.']], 'bullets' => ['Product search and comparison', 'Stock checks', 'Order status', 'Several languages']],
        'inbox' => ['chip' => 'Unified inbox', 'title' => 'Every conversation in one place', 'intro' => 'Messages from your channels arrive in one inbox.', 'benefits' => [['Channels', 'WhatsApp, Instagram, Messenger and X.'], ['Assignment', 'Share the work with your team.'], ['Context', 'Customer history beside each chat.']], 'bullets' => ['Human and AI replies', 'Takeover notices', 'Channel rules respected']],
        'store' => ['chip' => 'Store', 'title' => 'A shop that is easy to run', 'intro' => 'Products, stock and orders, set out clearly.', 'benefits' => [['Options', 'Sizes, colours and more.'], ['Stock', 'Low-stock warnings.'], ['Delivery', 'Shipping and digital delivery.']], 'bullets' => ['Step-by-step product form', 'Discount codes', 'Order history']],
        'payments' => ['chip' => 'Payments', 'title' => 'Get paid into your own account', 'intro' => 'Connect Bachs, Stripe, Paystack or Flutterwave.', 'benefits' => [['Your account', 'Money goes to you.'], ['Verified', 'Orders are marked paid only after confirmation.'], ['Links', 'Send a payment link in chat.']], 'bullets' => ['Several currencies', 'Refunds where the provider allows', 'Transaction history']],
        'ai-studio' => ['chip' => 'AI creative studio', 'title' => 'Promote what you sell', 'intro' => 'Create images and videos for your products.', 'benefits' => [['Images', 'Flyers, banners and mockups.'], ['Videos', 'Multi-scene promos with captions.'], ['Control', 'Preview and redo any scene.']], 'bullets' => ['Sized for social platforms', 'Monthly allowance by plan']],
    ],
    'menu' => [
        'Sell' => [['Online store', 'features/store', 'Products and orders'], ['Payments', 'features/payments', 'Your own accounts'], ['Unified inbox', 'features/inbox', 'All your chats']],
        'AI' => [['AI sales agent', 'features/ai-sales-agent', 'Answers customers'], ['AI setup assistant', 'features/ai-setup', 'Set up by chatting'], ['Creative studio', 'features/ai-studio', 'Images and videos']],
        'Learn' => [['Pricing', 'pricing', 'Plans and prices'], ['Help', 'help', 'Common questions'], ['Contact', 'contact', 'Talk to a person']],
    ],
    'footer' => [
        'Product' => [['All features', 'features'], ['Online store', 'features/store'], ['Unified inbox', 'features/inbox'], ['Payments', 'features/payments'], ['Pricing', 'pricing'], ['Compare plans', 'pricing#compare']],
        'AI tools' => [['AI sales agent', 'features/ai-sales-agent'], ['AI setup assistant', 'features/ai-setup'], ['AI creative studio', 'features/ai-studio']],
        'Resources' => [['Help centre', 'help'], ['Blog', 'blog'], ['Blog RSS feed', 'blog.rss'], ['Sitemap', 'sitemap.xml']],
        'Company' => [['Contact us', 'contact'], ['Careers', 'careers'], ['Create your account', 'register'], ['Sign in', 'login']],
        'Legal' => [['Terms of Service', 'legal/terms-of-service'], ['Privacy Policy', 'legal/privacy-policy'], ['Cookie Policy', 'legal/cookie-policy'], ['Refund and Cancellation', 'legal/refund-policy'], ['Acceptable Use', 'legal/acceptable-use-policy']],
    ],
];
