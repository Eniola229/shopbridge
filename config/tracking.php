<?php

/*
 * Ad tracking and analytics for Shopbridge's own site and app (not for merchants' customers).
 * A service with missing values shows "Not configured" in Admin > Tracking and loads nothing.
 */
return [
    'meta' => ['pixel_id' => env('META_PIXEL_ID'), 'token' => env('META_CAPI_TOKEN'), 'test_code' => env('META_TEST_EVENT_CODE'), 'version' => env('META_CAPI_VERSION', 'v26.0')],
    'tiktok' => ['pixel_id' => env('TIKTOK_PIXEL_ID'), 'token' => env('TIKTOK_EVENTS_TOKEN'), 'test_code' => env('TIKTOK_TEST_EVENT_CODE')],
    'x' => ['pixel_id' => env('X_PIXEL_ID'), 'consumer_key' => env('X_ADS_CONSUMER_KEY'), 'consumer_secret' => env('X_ADS_CONSUMER_SECRET'),
        'access_token' => env('X_ADS_ACCESS_TOKEN'), 'token_secret' => env('X_ADS_TOKEN_SECRET')],
    'ga4' => ['measurement_id' => env('GA4_MEASUREMENT_ID'), 'api_secret' => env('GA4_API_SECRET')],
    'google_ads' => ['id' => env('GOOGLE_ADS_ID')],
    'search_console' => env('GOOGLE_SITE_VERIFICATION'),

    'services' => ['meta' => 'Meta', 'tiktok' => 'TikTok', 'x' => 'X', 'ga4' => 'Google Analytics 4', 'google_ads' => 'Google Ads'],

    // Our event => the name each service expects. X and Google Ads use ids you create in their dashboards.
    'events' => [
        'page_view' => ['label' => 'Page view', 'meta' => 'PageView', 'tiktok' => 'Pageview', 'x' => null, 'ga4' => 'page_view', 'google_ads' => null],
        'view_content' => ['label' => 'Pricing and feature pages', 'meta' => 'ViewContent', 'tiktok' => 'ViewContent', 'x' => env('X_EVENT_VIEW_CONTENT'), 'ga4' => 'view_content', 'google_ads' => env('GOOGLE_ADS_LABEL_VIEW_CONTENT')],
        'registration' => ['label' => 'Sign-up', 'meta' => 'CompleteRegistration', 'tiktok' => 'CompleteRegistration', 'x' => env('X_EVENT_REGISTRATION'), 'ga4' => 'sign_up', 'google_ads' => env('GOOGLE_ADS_LABEL_REGISTRATION')],
        'trial_started' => ['label' => 'Trial started', 'meta' => 'StartTrial', 'tiktok' => 'StartTrial', 'x' => env('X_EVENT_TRIAL_STARTED'), 'ga4' => 'trial_started', 'google_ads' => env('GOOGLE_ADS_LABEL_TRIAL_STARTED')],
        'checkout_started' => ['label' => 'Checkout opened', 'meta' => 'InitiateCheckout', 'tiktok' => 'InitiateCheckout', 'x' => env('X_EVENT_CHECKOUT_STARTED'), 'ga4' => 'begin_checkout', 'google_ads' => env('GOOGLE_ADS_LABEL_CHECKOUT_STARTED')],
        'subscription_started' => ['label' => 'First paid plan', 'meta' => 'Subscribe', 'tiktok' => 'Subscribe', 'x' => env('X_EVENT_SUBSCRIPTION_STARTED'), 'ga4' => 'subscribe', 'google_ads' => env('GOOGLE_ADS_LABEL_SUBSCRIPTION_STARTED')],
        'purchase' => ['label' => 'Every payment, including renewals', 'meta' => 'Purchase', 'tiktok' => 'Purchase', 'x' => env('X_EVENT_PURCHASE'), 'ga4' => 'purchase', 'google_ads' => env('GOOGLE_ADS_LABEL_PURCHASE')],
        'lead' => ['label' => 'Contact form', 'meta' => 'Lead', 'tiktok' => 'Lead', 'x' => env('X_EVENT_LEAD'), 'ga4' => 'generate_lead', 'google_ads' => env('GOOGLE_ADS_LABEL_LEAD')],
    ],
];
