<?php

namespace App\Services;

/**
 * The starting texts of the eight content pages. They are TEMPLATES: every one starts with a notice that it must be reviewed by the shop and a
 * lawyer before going live, and the system keeps warning (dashboard, preflight) until each page has been edited and marked as reviewed by an Admin.
 * {{tokens}} are filled from Shop identity and the privacy settings when the page is shown (see ContentPages::TOKENS).
 */
final class ContentPageTemplates
{
    public const NOTICE = 'This text must be reviewed by the shop and a lawyer before going live.';

    private static function notice(): string
    {
        return '<p><strong>TEMPLATE: '.self::NOTICE.'</strong> Remove this line when you have edited the page.</p>';
    }

    /** @return array<string,array{title:string,description:string,body:string}> slug => page */
    public static function all(): array
    {
        $n = self::notice();

        return [
            'about' => [
                'title' => 'About us',
                'description' => 'About {{shop_name}}, a licensed pharmacy: who we are and how we work.',
                'body' => $n.'<h2>Who we are</h2><p>{{shop_name}} is a licensed pharmacy at {{shop_address}}. Our drug licence number is {{licence_no}}.</p>'
                    .'<h2>How we work</h2><ul><li>We sell genuine medicines bought from approved suppliers.</li><li>We store medicines correctly and never sell expired stock.</li><li>Prescription medicines are checked by a pharmacist.</li></ul>'
                    .'<p>Questions? Call us on {{shop_phone}}.</p>',
            ],
            'contact' => [
                'title' => 'Contact us',
                'description' => 'How to reach {{shop_name}}: address, phone, WhatsApp and opening hours.',
                'body' => $n.'<p>Visit us at {{shop_address}}, call {{shop_phone}}, or write to {{shop_email}}.</p><p>Our opening hours are shown at the bottom of every page. For a health question, please speak to a pharmacist: we cannot give medical advice by chat or message.</p>',
            ],
            'delivery-information' => [
                'title' => 'Delivery information',
                'description' => 'Where we deliver, how long it takes, what it costs and how to pay.',
                'body' => $n.'<h2>Where and when</h2><p>[Shop to write: the areas you deliver to and the usual delivery time.] You can see whether we deliver to your area at checkout.</p>'
                    .'<h2>What it costs</h2><p>[Shop to write: delivery charges, free-delivery amount, and whether the charge includes VAT (ask your accountant).]</p>'
                    .'<h2>How to pay</h2><p>[Shop to write: cash on delivery and the other payment methods you accept.]</p>'
                    .'<h2>Collecting from the shop</h2><p>You can also choose pickup and collect your order at {{shop_address}}.</p>',
            ],
            'returns-and-refunds' => [
                'title' => 'Returns and refunds',
                'description' => 'When medicines can be returned, how refunds are made and how long they take.',
                'body' => $n.'<h2>Returns</h2><p>[Shop to write: which medicines can be returned and within how many days. Medicines are normally not taken back once they have left the pharmacy unless they are wrong, damaged or expired: check the law and DGDA rules.]</p>'
                    .'<h2>Refunds</h2><p>[Shop to write: how a refund is paid (the original payment method) and how long it takes.]</p>'
                    .'<h2>How to ask</h2><p>Call {{shop_phone}} with your order number.</p>',
            ],
            'privacy-policy' => [
                'title' => 'Privacy policy',
                'description' => 'What personal information {{shop_name}} keeps when you use the online store, why, and for how long.',
                'body' => $n
                    .'<p>This page explains what {{shop_name}} ("we") keeps about you when you use this online store, and what we do with it.</p>'
                    .'<h2>What we keep</h2><ul>'
                    .'<li><strong>Your account:</strong> your name, your mobile phone number (checked with a one-time code sent by SMS), your language, and your password (stored only in scrambled form).</li>'
                    .'<li><strong>Your addresses:</strong> the delivery addresses and phone numbers you enter.</li>'
                    .'<li><strong>Your orders:</strong> what you ordered, the date, the amount, how you paid (and a payment reference), the delivery details and the status.</li>'
                    .'<li><strong>Prescriptions:</strong> if you order a medicine that needs one, the picture or PDF you upload, the doctor name and the date you enter. Only our pharmacist and the shop administrator can open it, and every time it is opened is recorded. {{rx_ai_sentence}}</li>'
                    .'<li><strong>Medicine requests:</strong> the medicine you asked for, your name, phone number and note.</li>'
                    .'<li><strong>Refill reminders:</strong> if you switch them on, the medicines and the days between reminders.</li>'
                    .'<li><strong>Messages:</strong> text messages we send you (for example a code or a reminder: we keep only a masked label of your number and the delivery status) and, if you chat with us on WhatsApp or Messenger, your sender number and the messages.</li>'
                    .'<li><strong>Purchases in the shop:</strong> if you give your phone number at the counter and verify it here, we link your shop purchases to your account.</li>'
                    .'<li><strong>Technical records:</strong> to protect the site from abuse we count requests per internet address for a short time. Staff actions on your data are written to an activity log.</li></ul>'
                    .'<h2>What stays in your browser</h2><p>We store your login, your language choice and your shopping cart in your own browser. We do not use advertising or tracking cookies.</p>'
                    .'<h2>Why we use it</h2><p>To take and deliver your order, to check prescriptions as the law requires, to contact you about your order, to keep the pharmacy records the law requires, and to keep the site safe. We do not sell your information.</p>'
                    .'<h2>Who sees it</h2><p>Our pharmacists and staff, only as far as their work needs. Delivery staff see the address, phone and items of the orders they deliver, and never your prescription. Our delivery partners and payment providers receive only what they need to deliver or take payment. [Shop to write: the names of the courier, payment and SMS providers you use.]</p>'
                    .'<h2>How long we keep it</h2><ul>'
                    .'<li>Activity-log entries: personal text in them is removed after {{retention_audit_days}} days.</li>'
                    .'<li>Chat messages: the text and the sender number are removed after {{retention_chat_days}} days.</li>'
                    .'<li>Closed medicine requests: your name, phone number and note are removed {{retention_request_days}} days after the request is closed.</li>'
                    .'<li>Notes on closed staff tasks: removed after {{retention_task_days}} days.</li>'
                    .'<li>Orders, invoices and prescriptions: kept as pharmacy and tax records. [Shop to write: how long, as the law requires.]</li></ul>'
                    .'<h2>Your choices</h2><p>You can see your account and orders after you log in. To correct or delete your information, call {{shop_phone}} or write to {{shop_email}}. We may have to keep some records because the law requires it.</p>',
            ],
            'terms' => [
                'title' => 'Terms of use',
                'description' => 'The terms for using the {{shop_name}} online store.',
                'body' => $n.'<h2>Using the store</h2><p>[Shop and lawyer to write: who may order, accuracy of the information you give, what happens if an item is out of stock, how and when an order is confirmed.]</p>'
                    .'<h2>Prices</h2><p>Prices are in Bangladesh taka. [Shop to write: whether prices include VAT.]</p>'
                    .'<h2>Medicines</h2><p>Medicine information on this site is not medical advice. Ask a pharmacist or doctor how to use any medicine.</p>'
                    .'<h2>Contact</h2><p>{{shop_name}}, {{shop_address}}, {{shop_phone}}. Drug licence {{licence_no}}.</p>',
            ],
            'prescription-medicine-policy' => [
                'title' => 'Prescription medicine policy',
                'description' => 'How prescription medicines are sold: what we ask for and what we cannot sell online.',
                'body' => $n.'<h2>Prescription medicines</h2><p>[Shop and lawyer to write, after confirming the DGDA rules: whether prescription medicines can be ordered online, what you must upload, and that a pharmacist checks every prescription before the order is confirmed.]</p>'
                    .'<h2>Controlled medicines</h2><p>Controlled medicines (narcotic and psychotropic) are never sold online. They are available in the shop only, with a valid prescription, and details are recorded as the law requires.</p>'
                    .'<h2>No medical advice</h2><p>We do not give dosing or treatment advice by chat or message. Please speak to a pharmacist or your doctor.</p>',
            ],
            'faq' => [
                'title' => 'Frequently asked questions',
                'description' => 'Answers to common questions about ordering, delivery, payment and prescriptions.',
                'body' => $n.'<h2>How do I order?</h2><p>Create an account, verify your phone number, add medicines to the cart and check out.</p>'
                    .'<h2>Can I order a prescription medicine?</h2><p>[Shop to write, after the DGDA rules are confirmed.]</p>'
                    .'<h2>How do I track my order?</h2><p>[Shop to write: how customers see the status of an order.]</p>'
                    .'<h2>What if a medicine is out of stock?</h2><p>You can ask us to tell you when it arrives: use the request form. A request does not reserve stock or take any payment.</p>'
                    .'<h2>Who do I call?</h2><p>{{shop_phone}}.</p>',
            ],
        ];
    }

    /** @return list<string> */
    public static function slugs(): array
    {
        return array_keys(self::all());
    }
}
