<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Help articles and common questions.
 * Run: php artisan db:seed --class=HelpArticleSeeder
 * Safe to run again: it adds what is missing, upgrades the untouched starter articles,
 * and never overwrites anything edited in admin.
 */
class HelpArticleSeeder extends Seeder
{
    public function run(): void
    {
        $starter = require resource_path('content/help.php');

        foreach ($this->articles() as [$slug, $category, $context, $title, $summary, $body]) {
            $old = DB::table('contents')->where('type', 'help')->where('slug', $slug)->first();
            $row = ['category' => $category, 'title' => $title, 'summary' => $summary, 'body' => trim($body), 'format' => 'markdown', 'updated_at' => now()];

            if (! $old) {
                // One article per dashboard page, so the page's help link stays predictable.
                if ($context && DB::table('contents')->where('type', 'help')->where('context', $context)->exists()) {
                    $context = null;
                }
                DB::table('contents')->insert($row + ['id' => (string) Str::orderedUuid(), 'type' => 'help', 'slug' => $slug, 'context' => $context, 'status' => 'published', 'published_at' => now(), 'created_at' => now()]);
            } elseif (isset($starter[$slug]) && trim($old->body) === trim($starter[$slug][4])) {
                DB::table('contents')->where('id', $old->id)->update($row);
            }
        }

        foreach ($this->questions() as $i => [$question, $answer]) {
            DB::table('contents')->insertOrIgnore([
                'id' => (string) Str::orderedUuid(), 'type' => 'faq', 'slug' => Str::slug(Str::limit($question, 100, '')), 'title' => $question,
                'body' => $answer, 'format' => 'markdown', 'places' => 'help,popup', 'sort' => 200 + $i * 10,
                'status' => 'published', 'published_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** [slug, topic, dashboard page, title, summary, Markdown body] */
    private function articles(): array
    {
        return [
['getting-started', 'Getting started', 'app.dashboard', 'How to set up your online shop', 'Go from a new account to your first sale.', <<<'MD'
## Before you start
Have your business name, a few product photos and prices, and a payment account ready.

## Steps
1. Create your account and confirm your email.
2. Choose a plan.
3. Open **Home** and follow the setup steps. You can skip any step and come back.
4. Fill in **Business**: name, logo, delivery zones and tax.
5. [Add your first product](/help/add-products) or booking.
6. [Connect a payment account](/help/take-payments) under **Accounts**.
7. [Connect a channel](/help/connect-channels) so customers can message you.
8. Switch on the [AI assistant](/help/ai-assistant) once your details are correct.

## Check your work
Place a small test order yourself before sharing your store link.
MD],
['setup-by-chatting', 'Getting started', null, 'Set up your shop by chatting with AI', 'Describe your business and confirm the suggested changes.', <<<'MD'
The AI setup assistant turns a plain description into shop settings.

1. Open the setup chat from your setup steps.
2. Describe your business, for example: "We sell handmade soap in London. A lavender bar is 6 pounds and we have 40."
3. Read the suggested changes and tick the ones you want.
4. Press **Confirm and save ticked**.

Nothing is saved until you confirm. Never type passwords or card details into the chat. **Start again** clears the conversation.
MD],
['add-products', 'Products', 'app.products', 'How to add a product', 'Name, photos, price, options and stock.', <<<'MD'
Open **Products**, then **Add a product**. The form has steps:

1. **What you are selling.** Name, category, description, and whether it is physical or digital.
2. **Photos.** Up to 8 (JPG, PNG or WebP). The first is the main picture.
3. **Price and stock.** Price, optional old price, SKU, stock and a low stock warning.
4. **Options.** Sizes or colours. Leave an option's price empty to use the main price.
5. **Check and save.** Put it on sale, or keep it as a draft.

Draft products are not offered to customers. Use **Save draft** if you want to finish later.
MD],
['import-products-csv', 'Products', null, 'Import products from a CSV file', 'Add many products at once, or export your list.', <<<'MD'
1. Make a CSV file with these column names: `name`, `price`, `sku`, `category`, `stock`.
2. `name` and `price` are required. Write prices as numbers only, such as `12.50`.
3. Open **Products** and choose **Import CSV**.

Imported products are saved as **drafts**, so add photos and check them before putting them on sale. One import takes up to 500 rows in a file of 1 MB or less. Rows with problems are skipped.

You can also export your product list to CSV from the same page.
MD],
['digital-products', 'Products', null, 'Sell digital products and downloads', 'Ebooks, music, videos and files delivered by private link.', <<<'MD'
1. Add a product and choose **Digital, nothing to ship**.
2. After saving, the files page opens. Upload PDF, ZIP, EPUB, MP3, MP4, JPG or PNG files. To return later, open **Products** and press **Files** beside the product.
3. When the order is marked paid, the buyer is emailed a private download link.

By default a link works 5 times and expires after 7 days. Your plan also limits file size and storage.

**Buyer lost the link?** Open the order and press **Send new download links**, or open the customer's downloads and use **Resend** or **Reset**.
MD],
['bundles-related-products', 'Products', null, 'Product bundles and related products', 'Sell items together and suggest more.', <<<'MD'
## Bundles
A bundle is several items sold at one price. Create a bundle, give it a name and photos, choose the items inside, set the **Bundle price** and save.

## Related products
Open a product's related products page and pick up to 12 items to show with it. You need at least one other product first.
MD],
['manage-inventory', 'Products', 'app.inventory', 'Track stock and inventory', 'Update stock, spot low items and see history.', <<<'MD'
Open **Inventory** to see stock for your products and options.

- Change a quantity and press **Update**.
- The stock history shows the latest 50 changes.
- Set **Low stock warning at** on the product to be warned in time.
- Export your inventory to CSV for counting or accounting.

Customers waiting for a sold out item can be told when it returns. See [automations](/help/automations).
MD],
['manage-orders', 'Orders', 'app.orders', 'Create and manage orders', 'Record an order and follow it to delivery.', <<<'MD'
## Create an order
Open **Orders**, create an order, choose the customer and products, pick delivery and add a discount code if any. Add a customer first if the list is empty.

## Order statuses
Waiting for payment, then **Paid**, **Processing**, **Ready for shipment**, **Shipped** and **Delivered**. An order can be cancelled before shipping, or marked refunded after payment.

The customer is emailed when the status changes, if they have an email address. Add an **Internal note** for your team only.

Marking an order refunded **does not send money back**. Refund it in your payment provider.
MD],
['order-tracking', 'Orders', null, 'Let customers track their order', 'A tracking page that needs no account.', <<<'MD'
Every store has a customer tracking page. You can find its address on the **Returns** page.

The customer enters their order reference and the email or phone number on the order. Both must match. They can then see the order's progress and, if returns are on, ask for a return or refund.
MD],
['returns-refunds', 'Orders', 'app.returns', 'Handle return and refund requests', 'Approve or decline requests from customers.', <<<'MD'
Customers ask from the tracking page and give a reason.

1. Open **Returns**.
2. Read the request and the order.
3. Press **Approve** or **Decline**.

If you approve a refund, send the money back through your payment provider, then mark the order **Refunded**.
MD],
['qr-code-ordering', 'Online store', 'app.shop', 'QR code and website ordering', 'Let customers order from a link, QR code or button.', <<<'MD'
1. Open **QR ordering** and turn public ordering on.
2. Copy your store link and share it in your bio or status.
3. Press **Make QR code** and print it for your counter, packaging or flyers.
4. To add an Order button to your website, copy the code shown on the page.

Changing your store name in the link breaks old links and printed QR codes, so choose carefully.
MD],
['custom-domain', 'Online store', 'app.domains', 'Use your own domain name', 'Show your store on shop.yourname.com.', <<<'MD'
Custom domains depend on your plan.

1. Open **Domain** and add your domain or subdomain.
2. Sign in where you bought the domain and add the DNS records shown.
3. Return and press **Check DNS**.

DNS changes can take a few hours. Check that the record names and values match exactly.
MD],
['take-payments', 'Payments', 'app.connections', 'Accept online payments with your own account', 'Connect Paystack, Flutterwave, Stripe or Bachs.', <<<'MD'
Money your customers pay goes to **your** payment account.

1. Open **Accounts** and choose a provider.
2. Paste the keys from that provider's dashboard and save.
3. Press **Test connection**.
4. Copy the webhook address shown and add it in the provider's settings.

An order is marked paid only after the provider confirms it. Keys are stored encrypted and never shown again.

**Still pending after payment?** The webhook address is usually missing or wrong.
MD],
['payment-links', 'Payments', null, 'Send a payment link to a customer', 'Collect payment for an order made in chat.', <<<'MD'
1. [Connect a payment account](/help/take-payments).
2. Open the order.
3. Press **Create payment link**.
4. Copy the link and send it to the customer.

The order changes to paid when the provider confirms the payment. You can also use the unfinished checkout [automation](/help/automations) to remind customers.
MD],
['discount-codes', 'Marketing', 'app.discounts', 'Create discount codes and free delivery offers', 'Percent off, fixed amount or free delivery.', <<<'MD'
Open **Discounts** and add a code.

- **Type:** percent off, fixed amount off, or free delivery.
- **Smallest order:** optional minimum spend.
- **Starts** and **Ends:** optional dates.
- **Total uses:** optional limit.

Customers can give the code in chat or on the order page. Switch a code off at any time.
MD],
['gift-cards', 'Online store', 'app.giftcards', 'Sell and issue gift cards', 'Sell cards online or create them yourself.', <<<'MD'
**Sell online:** switch on gift card sales on the **Gift cards** page. Online payments and public ordering must both be on. The card is emailed only after payment is confirmed.

**Create one yourself:** after taking payment another way, make a card on the same page.

A card can cover part of an order; the customer pays the rest online. You can switch a card off.
MD],
['wholesale-pricing', 'Online store', 'app.wholesale', 'Set wholesale prices', 'Lower unit prices for approved buyers.', <<<'MD'
1. Open **Wholesale**.
2. For each product, enter the wholesale unit price and minimum quantity.
3. Approve the customers who may buy at wholesale prices.

Leave a price empty to switch wholesale off for that product. You can remove an approved customer at any time.
MD],
['subscription-products', 'Online store', 'app.recurring', 'Sell products on subscription', 'Repeat orders for regular customers.', <<<'MD'
Open **Subscription products**, choose a product and how often it repeats. Customers subscribe on your store page.

Each time an order is due, the customer is emailed a payment link. **No card is stored or charged automatically.** You need online payments and public ordering on.

You can cancel a subscriber on the same page, and customers get a cancel link too.
MD],
['affiliate-programme', 'Marketing', 'app.affiliates', 'Run an affiliate programme', 'Reward people who bring you buyers.', <<<'MD'
1. Create a [discount code](/help/discount-codes).
2. Open **Affiliates** and give that code to an affiliate.
3. Customers enter the code in chat or on the order page.
4. After you pay an affiliate, record it as paid.

Shopbridge tracks what is owed; you send the money yourself.
MD],
['delivery', 'Shipping', 'app.business', 'Set delivery fees and tax', 'Delivery zones by country and tax rates.', <<<'MD'
Open **Business**.

**Delivery zones and fees:** write one zone per line with its name, countries, fee and the order total above which delivery is free. Customers pay the fee for their country.

**Tax by country:** add the rates that apply to you. Ask an accountant if you are unsure which rates to use.
MD],
['shipping-carriers', 'Shipping', null, 'Ship orders and buy labels', 'Get courier rates or record a shipment yourself.', <<<'MD'
## With a connected carrier
1. Connect the carrier under **Accounts**.
2. Add your pickup address on an order's shipping page.
3. Press **Get rates**, choose one, then **Buy label**.

## Without a carrier
Use **Record a shipment yourself**, which also covers local delivery and pickup. Update its status as it moves.

"No couriers cover this route" means none returned a rate for those addresses.
MD],
['bookings-appointments', 'Bookings', 'app.bookable', 'Take bookings and appointments', 'Services, rooms, seats and time slots.', <<<'MD'
1. Add a bookable item and choose its type.
2. Add the name, description, photos and place.
3. Set price (empty means free), capacity and any deposit.
4. Tick open days and hours, and set the time zone. Particular dates replace the weekly hours.
5. Write your cancellation policy and publish.

Rooms are booked by the night; other items use a length in minutes.
MD],
['manage-bookings', 'Bookings', 'app.bookings', 'Manage your booking calendar', 'Add, confirm and complete bookings.', <<<'MD'
Open **Bookings** to search and filter by item or status, or switch to the calendar.

Add a booking yourself for walk-in or phone customers, or create one from a chat in the **Inbox** and send a receipt. A pending booking can be confirmed or cancelled; a confirmed one can be completed or cancelled. You can export bookings to CSV.
MD],
['connect-channels', 'Messaging', 'app.channels', 'Connect WhatsApp, Instagram, Messenger and X', 'Bring customer messages into one place.', <<<'MD'
1. Open **Channels** and choose a platform.
2. Have ready what the card lists.
3. Press **Continue** and sign in on the platform's page.
4. Decide whether to reply to customers automatically on that channel.

If the platform asks for a website and you have none, use your store link. How many channels you can connect depends on your plan. X's encrypted chat messages may not reach Shopbridge.
MD],
['unified-inbox', 'Messaging', 'app.inbox', 'Use the shared inbox', 'Reply, assign and take over from the assistant.', <<<'MD'
The **Inbox** shows chats from your connected channels.

- Filter by all, unread, unassigned or assigned to me.
- Assign a chat to a team member.
- Change who handles it to take over from the AI.
- Save the person as a customer, see their orders and make a booking.
MD],
['reply-window-templates', 'Messaging', null, 'Why can I not send a WhatsApp message?', 'The reply window and message templates explained.', <<<'MD'
Messaging platforms only let a business reply for a limited time after the customer's last message. When that window closes, the inbox tells you.

- Wait until the customer writes again, or
- On WhatsApp, press **Send a template**. WhatsApp may charge for template messages.

This limit is set by the platform, not by your shop.
MD],
['ai-assistant', 'AI', 'app.assistant', 'Set up your AI sales assistant', 'Automatic replies that follow your rules.', <<<'MD'
The assistant answers from your own products, prices, stock and policies.

1. Open **AI assistant**.
2. Set its style and choose what it may do: not allowed, ask me first, or allowed. Only the owner can change these.
3. Turn on automatic replies for each channel.

Actions set to "ask me first" wait for you to **Approve** or **Reject**. The assistant stops as soon as you take over a chat. The page also shows your use this billing month.

**Tip:** clear product descriptions and policies give better answers.
MD],
['availability-check', 'AI', 'app.availability', 'Check availability from a picture or link', 'See what a customer would be told.', <<<'MD'
Open **Availability check**, upload a picture or paste a link, and press **Check**. You will see what a customer would be told when they send the same thing. The number of checks each month depends on your plan.
MD],
['ai-images-descriptions', 'AI', 'app.studio', 'Make product pictures and descriptions with AI', 'Create promotional images and product copy.', <<<'MD'
Open **AI Studio**.

**Pictures:** add a product first, pick a style or describe what you want, then generate. Finished pictures go to your library and can be chosen when you edit a product.

**Descriptions:** choose a product, add anything to mention, press **Write draft**, edit it, then **Save to product**.

Always check that pictures and words match the real item. Monthly limits depend on your plan.
MD],
['ai-videos', 'AI', 'app.videos', 'Make short product videos with AI', 'Storyboard, voiceover and video shapes.', <<<'MD'
1. Start a new video, pick a length and shape (9:16, 1:1 or 16:9) and describe it.
2. Edit the storyboard scene by scene. Add voiceover text or leave it empty.
3. Check how many seconds it uses, then make the video.

Putting the finished scenes together again uses no seconds. Length, scenes and resolution depend on your plan.
MD],
['ai-business-manager', 'AI', 'app.manager', 'Ask your AI business manager', 'Questions about sales, stock and customers.', <<<'MD'
Open **Business manager** and ask, for example:

- How were sales this week?
- What is low in stock?
- Which orders are unpaid?
- What should I promote?

If it proposes an action, you confirm or drop it. This feature depends on your plan.
MD],
['sales-insights', 'Marketing', 'app.insights', 'Sales forecasts and suggestions', 'Read what your recent sales suggest.', <<<'MD'
**Insights** looks only at your paid orders from the last 60 days. Forecasts are rough estimates, so use them alongside what you know about seasons and supply. With few orders there is little to show.
MD],
['manage-customers', 'Customers', 'app.customers', 'Manage your customer list', 'Profiles, orders, consent and export.', <<<'MD'
Open **Customers** to add, search and export. A customer's page shows their orders and activity, and whether they agreed to marketing.

Only mark consent when the person actually agreed. If someone asks to be removed, use **Delete customer details**.
MD],
['automations', 'Marketing', 'app.growth', 'Automate reminders and follow-ups', 'Recover unpaid orders and bring customers back.', <<<'MD'
Open **Marketing** and switch on what you want:

- **Unfinished checkout:** reminds a customer with an unpaid order.
- **Follow-up after delivery:** checks in after delivery.
- **Win back:** writes to customers who have not bought for a while.
- **Back in stock:** tells waiting customers.
- **Order updates:** tells the customer when the status changes.

Edit the waiting time and message. Words in braces such as `{name}` are filled in for you. Promotions reach only customers who agreed to marketing.
MD],
['campaigns-loyalty', 'Marketing', null, 'Send campaigns and reward loyal customers', 'Scheduled offers, loyalty rewards and referrals.', <<<'MD'
## Campaigns
On **Marketing**, name the campaign, write the message, choose chat, email or both, and send now or schedule it. Only customers who agreed to marketing receive it, and chat messages go only while the reply window is open.

## Loyalty and referrals
Set how many paid orders earn a reward, the reward percent, and the friend's discount. These depend on your plan.
MD],
['team-members', 'Account and team', 'app.team', 'Invite staff and choose their roles', 'Owner, Manager, Sales agent and Viewer.', <<<'MD'
Open **Team**, enter an email and pick a role.

- **Owner:** full control, including plan and channels.
- **Manager:** can add and change products.
- **Sales agent** and **Viewer:** can see products but not change them.

Invitation links work once and last 72 hours. Use **Resend** if one expired. You can change a role or remove a person at any time.
MD],
['multiple-stores', 'Account and team', 'app.business', 'Run more than one store', 'Add a business and switch between them.', <<<'MD'
Open your businesses list and create another business. Enter its name, category, location, delivery and promises, then save. Use **Switch to** to work in it. Each business keeps its own products, orders and customers. Your plan sets how many stores you can have.
MD],
['two-factor-password', 'Account and team', 'app.profile', 'Secure your account and reset your password', 'Two-factor sign-in, recovery codes and passwords.', <<<'MD'
## Forgot your password
Press **Forgot password** on the log in page and follow the email. Check your spam folder.

## Turn on two-factor
Open **Profile**, choose **Set up two-factor**, scan the code with an authenticator app and enter the code. Save your recovery codes somewhere safe. Each works once if you lose your phone.
MD],
['notifications', 'Account and team', 'app.notifications', 'Choose your notifications', 'Browser alerts and preferences.', <<<'MD'
Open **Notifications**. Press **Turn on notices in this browser** and allow them when asked. Set your preferences and language, then save. If nothing arrives, check that your browser and phone are not blocking notifications for this site.
MD],
['billing', 'Billing', 'app.billing', 'Plans, billing and invoices', 'Choose, change and pay for your plan.', <<<'MD'
Open **Billing**. Only the business owner can choose or change a plan.

- Pay monthly or yearly. Prices are in US dollars and paid securely on Bachs.
- **Manage billing** and your billing history are on the same page.
- Download invoices from the history.

After paying, the confirmation page checks by itself. Do not pay twice while it is still confirming.
MD],
['troubleshooting', 'Troubleshooting', null, 'Something is not working', 'Quick fixes for common problems.', <<<'MD'
- **Message did not send:** the [reply window](/help/reply-window-templates) may have closed. The inbox shows the reason.
- **Payment still pending:** check the webhook address in your [payment provider](/help/take-payments).
- **Picture did not upload:** use JPG, PNG or WebP within your plan's size limit.
- **Assistant not replying:** check that automatic replies are on and nobody has taken over the chat.
- **Email not arriving:** check spam and the address.

Still stuck? Contact us and say what you did, what you saw and the order reference.
MD],
        ];
    }

    private function questions(): array
    {
        return [
            ['Can I sell without a website?', 'Yes. Share your store link or QR code, and take orders through your connected chats.'],
            ['Can I sell digital products?', 'Yes. Buyers get a private download link after their order is paid.'],
            ['Which payment providers can I connect?', 'Paystack, Flutterwave, Stripe and Bachs. Availability depends on your country and the provider.'],
            ['Does marking an order refunded return the money?', 'No. Send the refund through your payment provider.'],
            ['Do my customers need an account to track an order?', 'No. They use the order reference with their email or phone number.'],
            ['Can my staff help me run the shop?', 'Yes. Invite them under Team and give each a role. Your plan sets how many people you can have.'],
        ];
    }
}
