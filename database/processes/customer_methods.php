<?php

/*
 * Customer acquisition C1 (owner brief 2026-12-27): the ways of finding customers, for the page "Find your customers". Each one is a process
 * of the library, so it is started, assigned, repeated and finished like any other. Adding a way is one line here and one process.
 *
 * - groups: in reading order. 'department' is the one that works on it. 'line' says what the business does. 'cost' is what it mostly takes: time, money or both.
 *   'first' is what the law needs before the first message or visit, where there is something.
 * - starts: where a business stands, and the ways that fit. A way is left out until its process is published.
 */
return [
    'starts' => [
        'none' => ['name' => 'You have no customers yet', 'about' => 'Start with people who already know you. Then make sure strangers can find you.',
            'methods' => ['finding-your-first-customers', 'getting-found-on-google-maps', 'networking-to-find-customers']],
        'few' => ['name' => 'You have a few customers and need more', 'about' => 'The customers you have are your best way to the next ones.',
            'methods' => ['asking-customers-for-introductions', 'earning-customer-reviews', 'working-with-referral-partners']],
        'business' => ['name' => 'You sell to other businesses', 'about' => 'Go to them, meet the person who decides, and ask before you write.',
            'methods' => ['visiting-businesses-to-sell', 'asking-permission-to-send-marketing-messages', 'phoning-people-who-agreed-to-a-call']],
        'steady' => ['name' => 'You have steady customers', 'about' => 'Keep them, sell more to them, and then try somewhere new.',
            'methods' => ['keeping-customers-coming-back', 'winning-customers-on-whatsapp', 'entering-a-new-market-or-area']],
    ],
    'groups' => [
        'people' => ['name' => 'People you know and meet', 'about' => 'One conversation at a time. It costs more time than money.', 'department' => 'sales', 'methods' => [
            'finding-your-first-customers' => ['line' => 'Win your first customers by hand, starting with people who know you.', 'cost' => 'time'],
            'asking-customers-for-introductions' => ['line' => 'Ask happy customers to pass your details to someone with the same need.', 'cost' => 'time'],
            'networking-to-find-customers' => ['line' => 'Meet buyers and partners at events, and turn a good talk into a meeting.', 'cost' => 'both'],
            'working-with-referral-partners' => ['line' => 'Agree with businesses that serve the same customers to recommend each other.', 'cost' => 'time'],
            'selling-at-markets-and-pop-ups' => ['line' => 'Take a small range to where people already shop, and hear what they say.', 'cost' => 'both', 'first' => 'Ask which permits you need'],
            'giving-talks-and-workshops' => ['line' => 'Answer one common question in front of a group that already meets.', 'cost' => 'time'],
            'demonstrating-what-you-sell' => ['line' => 'Let people try it on their own problem before they decide.', 'cost' => 'time', 'first' => 'If you approached them, they may cancel'],
            'exhibiting-at-a-trade-show' => ['line' => 'Meet many buyers from one industry in a few days, with a plan and a full budget.', 'cost' => 'both', 'first' => 'Read the agreement before you sign'],
            'joining-an-industry-association' => ['line' => 'Be in the list buyers look at, and known to members who pass on work.', 'cost' => 'both', 'first' => 'Legal registration comes before membership'],
        ]],
        'found' => ['name' => 'Being found', 'about' => 'The customer is already looking. Your work is to show up and be easy to trust.', 'department' => 'marketing', 'methods' => [
            'getting-found-on-google-maps' => ['line' => 'Show up when somebody nearby searches for what you do.', 'cost' => 'time'],
            'earning-customer-reviews' => ['line' => 'Ask every customer for an honest review, and answer each one.', 'cost' => 'time'],
            'setting-up-a-website-and-online-presence' => ['line' => 'Give people one place to see what you do and how to reach you.', 'cost' => 'both'],
            'advertising-on-google-search' => ['line' => 'Pay to be seen by people who search for what you do, with a limit you set.', 'cost' => 'money'],
            'selling-on-an-online-marketplace' => ['line' => 'List a few products where buyers already are, once the sum works after every fee.', 'cost' => 'both', 'first' => 'Buyers may cancel within seven days'],
        ]],
        'content' => ['name' => 'Messages, posts and adverts', 'about' => 'Reach many people at once. It takes weeks of showing up before you can judge it.', 'department' => 'marketing', 'methods' => [
            'winning-customers-on-whatsapp' => ['line' => 'Answer fast, show what you sell and follow up in the app customers already use.', 'cost' => 'time', 'first' => 'Offers only to people who agreed'],
            'posting-on-social-media-every-week' => ['line' => 'Post on one or two platforms where your customers are, every week.', 'cost' => 'time'],
            'making-short-videos-to-find-customers' => ['line' => 'Answer one customer question in half a minute, filmed on your phone.', 'cost' => 'time', 'first' => 'Ask people before you show them'],
            'winning-customers-on-linkedin' => ['line' => 'Become a familiar name to the people who buy for other businesses.', 'cost' => 'time', 'first' => 'Ask before you send an offer'],
            'advertising-on-facebook-and-instagram' => ['line' => 'Pay to show a post that already worked to more people near you.', 'cost' => 'money'],
            'advertising-with-flyers-and-local-media' => ['line' => 'Put one offer in front of one area, on paper or on local radio.', 'cost' => 'money', 'first' => 'Ask the municipality where it is allowed'],
            'planning-and-running-a-marketing-campaign' => ['line' => 'Put one message in front of one audience, with a budget and an end date.', 'cost' => 'money'],
        ]],
        'approach' => ['name' => 'Going to them', 'about' => 'You choose who to approach. The law limits how, so each of these starts with what you may do.', 'department' => 'sales', 'methods' => [
            'visiting-businesses-to-sell' => ['line' => 'Walk in, find out what they need and book the next step.', 'cost' => 'time', 'first' => 'A short written check first'],
            'asking-permission-to-send-marketing-messages' => ['line' => 'Ask once whether you may write to someone, and write only to those who say yes.', 'cost' => 'time', 'first' => 'One request, once'],
            'phoning-people-who-agreed-to-a-call' => ['line' => 'Phone people who asked, agreed or already buy from you, with a plan for the call.', 'cost' => 'time', 'first' => 'Only people who agreed or are customers'],
        ]],
        'organisations' => ['name' => 'Through other organisations', 'about' => 'Larger buyers and partners. Slower to win, with more paperwork.', 'department' => 'sales', 'methods' => [
            'subcontracting-for-larger-businesses' => ['line' => 'Do one part of the jobs that larger businesses win.', 'cost' => 'time'],
            'getting-on-the-supplier-list-of-a-large-company' => ['line' => 'Get your papers in order, and meet the person inside who needs what you sell.', 'cost' => 'time'],
            'selling-through-resellers-and-agents' => ['line' => 'Let a shop, distributor or agent sell to people you cannot reach.', 'cost' => 'time', 'first' => 'A written agreement first'],
            'registering-on-the-central-supplier-database' => ['line' => 'Get on the list that government buys from.', 'cost' => 'time'],
            'bidding-for-a-government-tender' => ['line' => 'Choose the right tender and send a complete bid.', 'cost' => 'time'],
            'forming-a-partnership-or-joint-venture' => ['line' => 'Join with another business to win work neither could do alone.', 'cost' => 'both'],
            'exporting-for-the-first-time' => ['line' => 'Sell to a buyer in another country.', 'cost' => 'both'],
        ]],
        'kept' => ['name' => 'Customers you already have', 'about' => 'They know you, so they need the least convincing.', 'department' => 'sales', 'methods' => [
            'keeping-customers-coming-back' => ['line' => 'Look after people who bought, so that they buy again.', 'cost' => 'time', 'first' => 'Similar products only, with a way to stop'],
            'selling-more-to-customers-you-have' => ['line' => 'Offer one useful thing that goes with what they bought.', 'cost' => 'time', 'first' => 'Similar products only, with a way to stop'],
            'winning-back-past-customers' => ['line' => 'Contact people who stopped buying, one by one, and find out why.', 'cost' => 'time', 'first' => 'Not the ones who said stop'],
            'collecting-and-acting-on-customer-feedback' => ['line' => 'Find out what customers think and change one thing a month.', 'cost' => 'time'],
            'entering-a-new-market-or-area' => ['line' => 'Take what already sells to a new area or a new kind of customer.', 'cost' => 'both'],
        ]],
    ],
];
