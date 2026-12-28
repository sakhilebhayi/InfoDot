<?php

/*
 * Customer acquisition C2 (owner brief 2026-12-27): which ways of finding customers (customer_methods.php) suit which business. Fixed rules,
 * so the same answers always give the same list, each with its reason. No way is ever called the best one.
 *
 *   buyers   who usually buys from each kind of business (a key of database/journey/kinds.php). What the business says about itself comes
 *            first (App\Services\Journey\CustomerFit)
 *              homes       people who buy for themselves or their home     businesses  other businesses and organisations
 *              passers_by  people who come past                            government  departments, municipalities, state schools and clinics
 *              online      people who buy on the internet
 *   rules    for each way, the first rule that holds decides. A condition on something that was not said never holds, so [] comes last
 *              label   fits: it suits the business. later: something comes first. unlikely: it rarely suits this business
 *              when    conditions of App\Services\Journey\JourneyFacts, and buyers: at least one of these buys from the business
 *              rank    for fits: the lowest is shown first
 *              reason  the sentence shown. It says why, never how well it works: InfoDot has no figures for that
 *   by_hand  for the kinds of business the owner chose to begin with: their own order and reasons. A way that comes later, or is unlikely,
 *            by its rule stays so
 */

$new = ['stage' => ['idea', 'starting']];
$trading = ['stage' => ['running', 'growing', 'established']];
$public = ['homes', 'passers_by', 'online'];

$shop = [
    'getting-found-on-google-maps' => 'Your hours, photos and place on the map help somebody nearby decide to come in.',
    'keeping-customers-coming-back' => 'A shop lives from people who come again.',
    'winning-customers-on-whatsapp' => 'People can ask whether you have it before they travel.',
    'posting-on-social-media-every-week' => 'New stock is easy to show in a photo.',
    'earning-customer-reviews' => 'A stranger choosing between two shops can read what others say.',
];

return [
    'buyers' => [
        'shop' => ['homes', 'passers_by'],
        'spaza-shop' => ['homes', 'passers_by'],
        'clothing-shop' => ['homes', 'passers_by'],
        'hardware-store' => ['homes', 'businesses', 'passers_by'],
        'online-shop' => ['homes', 'online'],
        'restaurant' => ['homes', 'passers_by'],
        'bakery' => ['homes', 'passers_by'],
        'catering' => ['homes', 'businesses'],
        'food-truck' => ['homes', 'passers_by'],
        'guest-house' => ['homes', 'businesses', 'government'],
        'renovations' => ['homes', 'businesses'],
        'handyman' => ['homes', 'businesses'],
        'cleaning' => ['homes', 'businesses'],
        'garden-service' => ['homes', 'businesses'],
        'hair-salon' => ['homes', 'passers_by'],
        'tutoring' => ['homes'],
        'car-wash' => ['homes', 'passers_by'],
        'mobile-mechanic' => ['homes', 'businesses'],
        'phone-repair' => ['homes', 'businesses', 'passers_by'],
        'event-planning' => ['homes', 'businesses'],
        'courier' => ['homes', 'businesses'],
        'trucking' => ['businesses', 'government'],
        'consulting' => ['businesses', 'government'],
        'bookkeeping' => ['homes', 'businesses'],
        'it-support' => ['homes', 'businesses'],
        'web-design' => ['businesses', 'government'],
        'software' => ['businesses', 'government'],
        'poultry' => ['passers_by', 'businesses'],
        'vegetable-farm' => ['passers_by', 'businesses'],
        'film-and-tv-production' => ['businesses', 'government'],
        'video-production' => ['homes', 'businesses'],
        'post-production' => ['businesses'],
        'animation-studio' => ['businesses'],
        'film-equipment-rental' => ['businesses'],
        'screenwriting' => ['businesses'],
        'casting-agency' => ['businesses'],
        'film-locations' => ['businesses'],
        'cinema' => ['homes', 'passers_by'],
        'subtitling-and-dubbing' => ['businesses'],
        'documentaries' => ['businesses', 'government'],
        'record-label' => ['businesses'],
        'recording-studio' => ['homes', 'businesses'],
        'musician' => ['homes', 'businesses'],
        'artist-management' => ['businesses'],
        'dj' => ['homes', 'businesses'],
        'music-school' => ['homes'],
        'music-publishing' => ['businesses'],
        'entertainment-merchandise' => ['homes', 'online'],
        'podcasting' => ['businesses', 'online'],
        'online-radio' => ['businesses', 'online'],
        'advertising-agency' => ['businesses', 'government'],
        'outdoor-advertising' => ['businesses', 'government'],
        'graphic-design' => ['businesses', 'government'],
        'social-media-management' => ['businesses', 'government'],
        'public-relations' => ['businesses', 'government'],
        'photography' => ['homes', 'businesses'],
        'brand-activations' => ['businesses', 'government'],
        'media-buying' => ['businesses', 'government'],
        'event-management' => ['businesses', 'government'],
        'concert-promotion' => ['homes', 'passers_by', 'online'],
        'stage-sound-and-lighting' => ['homes', 'businesses'],
        'exhibitions' => ['businesses', 'government'],
        'event-ticketing' => ['businesses'],
        'nightclub-or-venue' => ['homes', 'passers_by'],
        'corporate-entertainment' => ['homes', 'businesses'],
        'sports-events' => ['homes', 'passers_by', 'online'],
        'voice-over' => ['businesses'],
        'theatre-production' => ['homes', 'passers_by', 'online'],
        'stand-up-comedy' => ['homes', 'businesses'],
        'talent-and-modelling-agency' => ['businesses'],
        'dance-school' => ['homes'],
        'content-creator' => ['businesses', 'online'],
        'influencer-agency' => ['businesses'],
        'online-publication' => ['businesses', 'online'],
        'online-courses' => ['homes', 'businesses', 'online'],
        'live-streaming' => ['homes', 'businesses'],
        'video-games' => ['businesses', 'online'],
        'esports' => ['businesses', 'online'],
        'gaming-lounge' => ['homes', 'passers_by'],
        'virtual-reality' => ['businesses', 'government'],
        'game-testing' => ['businesses'],
        'fashion-label' => ['homes', 'online'],
        'fashion-shows' => ['homes', 'passers_by', 'online'],
        'makeup-and-hair' => ['homes', 'businesses'],
        'costume-hire' => ['homes', 'businesses'],
        'book-publishing' => ['homes', 'online'],
        'literary-agency' => ['businesses'],
        'heritage-and-art' => ['homes', 'passers_by', 'online'],
        'electrical-contracting' => ['homes', 'businesses', 'government'],
        'network-installation' => ['businesses', 'government'],
        'cctv-and-access-control' => ['homes', 'businesses'],
        'motor-workshop' => ['homes', 'businesses'],
        'furniture-making' => ['homes', 'businesses'],
        'plumbing' => ['homes', 'businesses', 'government'],
        'small-building' => ['homes', 'businesses', 'government'],
        'roofing' => ['homes', 'businesses', 'government'],
        'waterproofing' => ['homes', 'businesses'],
        'painting' => ['homes', 'businesses'],
        'tiling' => ['homes', 'businesses'],
        'ceilings-and-drywall' => ['homes', 'businesses'],
        'paving-and-landscaping' => ['homes', 'businesses', 'government'],
        'welding-and-steelwork' => ['homes', 'businesses'],
        'aluminium-and-glass' => ['homes', 'businesses'],
        'solar-and-inverters' => ['homes', 'businesses'],
        'generators' => ['homes', 'businesses', 'government'],
        'air-conditioning-and-refrigeration' => ['homes', 'businesses', 'government'],
        'appliance-repairs' => ['homes', 'businesses'],
        'motor-and-pump-repairs' => ['businesses', 'government'],
        'automation-and-control' => ['businesses', 'government'],
        'gas-installation' => ['homes', 'businesses'],
        'phone-and-computer-repairs' => ['homes', 'businesses', 'online'],
        'fibre-installation' => ['businesses', 'government'],
        'electric-fences-and-gate-motors' => ['homes', 'businesses'],
    ],

    'rules' => [
        'finding-your-first-customers' => [
            ['label' => 'fits', 'when' => $new, 'rank' => 1, 'reason' => 'You are starting, so begin with people who already know you.'],
            ['label' => 'unlikely', 'when' => $trading, 'reason' => 'You already have customers. Use it again when you offer something new.'],
            ['label' => 'fits', 'when' => [], 'rank' => 40, 'reason' => 'The place to begin if you have no customers yet.'],
        ],
        'asking-customers-for-introductions' => [
            ['label' => 'later', 'when' => $new, 'reason' => 'Once the first customers are pleased, ask who else needs you.'],
            ['label' => 'fits', 'when' => ['jobs' => true], 'rank' => 20, 'reason' => 'You work job by job, so the end of each good job is a moment to ask.'],
            ['label' => 'fits', 'when' => [], 'rank' => 45, 'reason' => 'A pleased customer can pass on your name, whatever you sell.'],
        ],
        'networking-to-find-customers' => [
            ['label' => 'fits', 'when' => ['buyers' => ['businesses', 'government']], 'rank' => 30, 'reason' => 'Other businesses buy from you, and an event puts several of them in one room.'],
            ['label' => 'unlikely', 'when' => ['buyers' => $public], 'reason' => 'You sell to the public, and few of them come to business events. A community fair may suit you better.'],
            ['label' => 'fits', 'when' => [], 'rank' => 60, 'reason' => 'Useful if other businesses buy from you.'],
        ],
        'working-with-referral-partners' => [
            ['label' => 'later', 'when' => $new, 'reason' => 'A partner puts their name behind you, so first have finished work to show.'],
            ['label' => 'fits', 'when' => ['jobs' => true], 'rank' => 25, 'reason' => 'Businesses that work before or after you meet your customers too.'],
            ['label' => 'fits', 'when' => [], 'rank' => 55, 'reason' => 'A business near you that serves the same people can send them to you.'],
        ],
        'getting-found-on-google-maps' => [
            ['label' => 'fits', 'when' => ['premises' => true], 'rank' => 10, 'reason' => 'People can come to you, so help them find the door.'],
            ['label' => 'fits', 'when' => ['buyers' => ['homes', 'passers_by'], 'jobs' => true], 'rank' => 10, 'reason' => 'You go to your customers, so show the areas you work in.'],
            ['label' => 'fits', 'when' => ['buyers' => ['passers_by']], 'rank' => 15, 'reason' => 'People nearby can see when you are open and where.'],
            ['label' => 'unlikely', 'when' => ['premises' => false, 'jobs' => false], 'reason' => 'Google accepts only a business that meets its customers in person.'],
            ['label' => 'fits', 'when' => [], 'rank' => 58, 'reason' => 'Only if you meet customers in person. Google does not accept a business that works only online.'],
        ],
        'earning-customer-reviews' => [
            ['label' => 'later', 'when' => $new, 'reason' => 'First finish work for a few customers. Then ask every one of them.'],
            ['label' => 'fits', 'when' => ['buyers' => $public], 'rank' => 30, 'reason' => 'A person who does not know you can read what your customers say.'],
            ['label' => 'fits', 'when' => [], 'rank' => 65, 'reason' => 'A business buyer may prefer a reference. A written comment you may quote can do the same work.'],
        ],
        'setting-up-a-website-and-online-presence' => [
            ['label' => 'fits', 'when' => ['buyers' => ['online']], 'rank' => 5, 'reason' => 'Your customers buy on the internet, so this is your front door.'],
            ['label' => 'fits', 'when' => ['buyers' => ['businesses', 'government']], 'rank' => 35, 'reason' => 'When somebody passes on your name, this is where the next person can check who you are.'],
            ['label' => 'fits', 'when' => [], 'rank' => 50, 'reason' => 'One place that shows what you do and how to reach you.'],
        ],
        'winning-customers-on-whatsapp' => [
            ['label' => 'fits', 'when' => ['buyers' => $public], 'rank' => 35, 'reason' => 'People can send a photo or an order and get an answer the same hour.'],
            ['label' => 'fits', 'when' => [], 'rank' => 62, 'reason' => 'Good for quick questions and bookings. Send quotes and contracts by email.'],
        ],
        'posting-on-social-media-every-week' => [
            ['label' => 'fits', 'when' => ['buyers' => $public], 'rank' => 45, 'reason' => 'You can show the work or the goods to people who are not looking for them yet.'],
            ['label' => 'fits', 'when' => [], 'rank' => 68, 'reason' => 'People who have heard of you can see what you are busy with. Give it months.'],
        ],
        'planning-and-running-a-marketing-campaign' => [
            ['label' => 'later', 'when' => $new, 'reason' => 'First learn which message brings customers. Then pay to spread it.'],
            ['label' => 'fits', 'when' => [], 'rank' => 75, 'reason' => 'When you know which message works, a campaign puts it in front of more people.'],
        ],
        'visiting-businesses-to-sell' => [
            ['label' => 'fits', 'when' => ['buyers' => ['businesses']], 'rank' => 40, 'reason' => 'You can walk in and meet the person who decides.'],
            ['label' => 'unlikely', 'when' => ['buyers' => ['homes', 'passers_by', 'online', 'government']], 'reason' => 'This is for selling to other businesses. Visiting people at home has stricter rules.'],
            ['label' => 'fits', 'when' => [], 'rank' => 70, 'reason' => 'Useful if other businesses near you could buy from you.'],
        ],
        'asking-permission-to-send-marketing-messages' => [
            ['label' => 'fits', 'when' => ['buyers' => ['businesses']], 'rank' => 50, 'reason' => 'You can name the businesses you want to reach and ask each one, once.'],
            ['label' => 'fits', 'when' => [], 'rank' => 72, 'reason' => 'Ask the people who already come to you, not strangers.'],
        ],
        'phoning-people-who-agreed-to-a-call' => [
            ['label' => 'later', 'when' => $new, 'reason' => 'You first need people who asked for a call, or who buy from you.'],
            ['label' => 'fits', 'when' => ['jobs' => true], 'rank' => 55, 'reason' => 'Good for a quote that went quiet, and for customers who may need you again.'],
            ['label' => 'unlikely', 'when' => ['buyers' => ['passers_by']], 'reason' => 'A call takes longer than a small sale is worth.'],
            ['label' => 'fits', 'when' => [], 'rank' => 74, 'reason' => 'Useful where people have questions before they buy.'],
        ],
        'registering-on-the-central-supplier-database' => [
            ['label' => 'fits', 'when' => ['buyers' => ['government']], 'rank' => 60, 'reason' => 'Departments and municipalities buy this kind of work, and this is the list they use.'],
            ['label' => 'unlikely', 'when' => [], 'reason' => 'Only if you want to sell to government.'],
        ],
        'bidding-for-a-government-tender' => [
            ['label' => 'later', 'when' => ['buyers' => ['government'], ...$new], 'reason' => 'First register on the supplier database and finish smaller work you can show.'],
            ['label' => 'fits', 'when' => ['buyers' => ['government']], 'rank' => 80, 'reason' => 'Government buys this kind of work. Choose one tender you can really deliver.'],
            ['label' => 'unlikely', 'when' => [], 'reason' => 'Only if you want to sell to government.'],
        ],
        'forming-a-partnership-or-joint-venture' => [
            ['label' => 'later', 'when' => $new, 'reason' => 'First show what you can do alone.'],
            ['label' => 'fits', 'when' => [], 'rank' => 85, 'reason' => 'For work that is too large for you alone.'],
        ],
        'exporting-for-the-first-time' => [
            ['label' => 'later', 'when' => $new, 'reason' => 'First sell well at home.'],
            ['label' => 'fits', 'when' => ['stock' => true], 'rank' => 90, 'reason' => 'Goods can travel. Begin with one buyer in one country.'],
            ['label' => 'unlikely', 'when' => [], 'reason' => 'Harder for work you do in person.'],
        ],
        'keeping-customers-coming-back' => [
            ['label' => 'later', 'when' => $new, 'reason' => 'You need customers first. Then this is where they stay.'],
            ['label' => 'fits', 'when' => [], 'rank' => 28, 'reason' => 'They know you already, so there is less to explain.'],
        ],
        'collecting-and-acting-on-customer-feedback' => [
            ['label' => 'later', 'when' => $new, 'reason' => 'Ask once there are customers who can tell you.'],
            ['label' => 'fits', 'when' => [], 'rank' => 70, 'reason' => 'It shows what to fix before you spend more on finding people.'],
        ],
        'entering-a-new-market-or-area' => [
            ['label' => 'fits', 'when' => ['stage' => ['growing', 'established']], 'rank' => 70, 'reason' => 'You have something that sells. Try it with new people.'],
            ['label' => 'later', 'when' => [], 'reason' => 'First do well with the customers and the area you have.'],
        ],
        // C6, first batch.
        'winning-customers-on-linkedin' => [
            ['label' => 'fits', 'when' => ['buyers' => ['businesses', 'government']], 'rank' => 48, 'reason' => 'The people who buy for other businesses can see there who you are.'],
            ['label' => 'unlikely', 'when' => ['buyers' => $public], 'reason' => 'You sell to the public, and people do not go there to shop.'],
            ['label' => 'fits', 'when' => [], 'rank' => 73, 'reason' => 'Useful if other businesses buy from you.'],
        ],
        'advertising-on-google-search' => [
            ['label' => 'later', 'when' => $new, 'reason' => 'First learn what a customer is worth to you. Then you know what an advert may cost.'],
            ['label' => 'fits', 'when' => ['jobs' => true], 'rank' => 66, 'reason' => 'People search for this kind of work when they need it.'],
            ['label' => 'fits', 'when' => ['buyers' => ['online']], 'rank' => 66, 'reason' => 'Your customers are on the internet already, and some search for what you sell.'],
            ['label' => 'unlikely', 'when' => ['buyers' => ['passers_by']], 'reason' => 'A click can cost more than a small sale leaves you.'],
            ['label' => 'fits', 'when' => [], 'rank' => 78, 'reason' => 'Only if people already search for what you do. Check that before you pay.'],
        ],
        'advertising-on-facebook-and-instagram' => [
            ['label' => 'later', 'when' => $new, 'reason' => 'First post without paying, and see what people answer.'],
            ['label' => 'fits', 'when' => ['buyers' => $public], 'rank' => 67, 'reason' => 'You can show a picture to people near you who are not looking for it yet.'],
            ['label' => 'unlikely', 'when' => ['buyers' => ['businesses', 'government']], 'reason' => 'A business buyer takes longer to decide, and rarely starts from a picture.'],
            ['label' => 'fits', 'when' => [], 'rank' => 79, 'reason' => 'For something that is easy to show in a picture.'],
        ],
        'selling-at-markets-and-pop-ups' => [
            ['label' => 'fits', 'when' => ['stock' => true, 'buyers' => $public], 'rank' => 38, 'reason' => 'You have goods people can pick up, and a market brings the people.'],
            ['label' => 'unlikely', 'when' => ['stock' => false], 'reason' => 'A market is for goods. For your work it is mainly a place to be seen.'],
            ['label' => 'fits', 'when' => [], 'rank' => 76, 'reason' => 'For goods people like to touch or taste before they buy.'],
        ],
        'selling-on-an-online-marketplace' => [
            ['label' => 'unlikely', 'when' => ['stock' => false], 'reason' => 'A marketplace is for goods that can be packed and sent.'],
            ['label' => 'later', 'when' => $new, 'reason' => 'First sell some by hand, so that you know your costs and what people like.'],
            ['label' => 'fits', 'when' => ['stock' => true, 'buyers' => ['online']], 'rank' => 42, 'reason' => 'You already send goods to people, and buyers are there.'],
            ['label' => 'fits', 'when' => [], 'rank' => 82, 'reason' => 'For goods that travel well and leave you enough after the fees.'],
        ],
        'subcontracting-for-larger-businesses' => [
            ['label' => 'fits', 'when' => ['jobs' => true, 'buyers' => ['businesses', 'government']], 'rank' => 46, 'reason' => 'Larger businesses win jobs with your kind of work in them.'],
            ['label' => 'unlikely', 'when' => ['buyers' => $public], 'reason' => 'You sell to the public, not one part of a larger job.'],
            ['label' => 'fits', 'when' => [], 'rank' => 77, 'reason' => 'For work that can be cut into parts. You need money to wait for the payment.'],
        ],
        'getting-on-the-supplier-list-of-a-large-company' => [
            ['label' => 'later', 'when' => $new, 'reason' => 'A large company asks who else you supply. First finish smaller work.'],
            ['label' => 'fits', 'when' => ['buyers' => ['businesses']], 'rank' => 64, 'reason' => 'Large companies buy from their own list. It takes months, so start beside other work.'],
            ['label' => 'unlikely', 'when' => ['buyers' => ['homes', 'passers_by', 'online', 'government']], 'reason' => 'This is for selling to large companies.'],
            ['label' => 'fits', 'when' => [], 'rank' => 84, 'reason' => 'Only if large companies could use what you sell.'],
        ],
        'selling-more-to-customers-you-have' => [
            ['label' => 'later', 'when' => $new, 'reason' => 'You need customers first. Then ask what else they need.'],
            ['label' => 'fits', 'when' => [], 'rank' => 44, 'reason' => 'They know how you work. Many may not know what else you do.'],
        ],
        // C6, second batch.
        'giving-talks-and-workshops' => [
            ['label' => 'unlikely', 'when' => ['stock' => true, 'buyers' => ['passers_by']], 'reason' => 'A talk takes hours, and a small sale leaves little. A display in the shop may do more.'],
            ['label' => 'fits', 'when' => ['buyers' => ['businesses', 'government']], 'rank' => 52, 'reason' => 'People who hire you want to know how you think. A talk shows them.'],
            ['label' => 'fits', 'when' => [], 'rank' => 69, 'reason' => 'Useful if customers ask the same question again and again.'],
        ],
        'demonstrating-what-you-sell' => [
            ['label' => 'fits', 'when' => ['stock' => true], 'rank' => 47, 'reason' => 'You have something people can hold and try before they pay.'],
            ['label' => 'fits', 'when' => [], 'rank' => 71, 'reason' => 'For something people doubt until they see it work.'],
        ],
        'exhibiting-at-a-trade-show' => [
            ['label' => 'later', 'when' => $new, 'reason' => 'A stand costs a lot. First find out what sells and what a customer is worth.'],
            ['label' => 'fits', 'when' => ['buyers' => ['businesses']], 'rank' => 76, 'reason' => 'Buyers from one industry come to one hall. Visit the show before you book.'],
            ['label' => 'unlikely', 'when' => ['buyers' => ['homes', 'passers_by', 'online', 'government']], 'reason' => 'Trade shows are for selling to businesses. A market or a home show is closer to your buyers.'],
            ['label' => 'fits', 'when' => [], 'rank' => 86, 'reason' => 'Only if other businesses buy from you.'],
        ],
        'making-short-videos-to-find-customers' => [
            ['label' => 'fits', 'when' => ['buyers' => $public], 'rank' => 56, 'reason' => 'People can watch you work, or see the goods in use, before they know you.'],
            ['label' => 'fits', 'when' => [], 'rank' => 74, 'reason' => 'Good for answering questions. A business buyer takes longer to act on one.'],
        ],
        'advertising-with-flyers-and-local-media' => [
            ['label' => 'fits', 'when' => ['buyers' => ['homes', 'passers_by']], 'rank' => 63, 'reason' => 'Your customers live close by, so you can choose the streets.'],
            ['label' => 'unlikely', 'when' => ['buyers' => ['businesses', 'government', 'online']], 'reason' => 'You would pay to reach many people who do not need this.'],
            ['label' => 'fits', 'when' => [], 'rank' => 80, 'reason' => 'For something people in one area can use this month.'],
        ],
        'selling-through-resellers-and-agents' => [
            ['label' => 'later', 'when' => $new, 'reason' => 'First sell it yourself, so that you know the costs and the questions.'],
            ['label' => 'unlikely', 'when' => ['jobs' => true], 'reason' => 'Your work depends on you. Partners who pass on your name fit better.'],
            ['label' => 'fits', 'when' => ['stock' => true, 'buyers' => ['online', 'businesses']], 'rank' => 59, 'reason' => 'A shop or agent can offer your goods where you have nobody.'],
            ['label' => 'fits', 'when' => [], 'rank' => 83, 'reason' => 'For something others can explain, with enough left to share.'],
        ],
        'joining-an-industry-association' => [
            ['label' => 'fits', 'when' => ['jobs' => true, 'buyers' => ['businesses', 'government']], 'rank' => 57, 'reason' => 'Some buyers look for a member of a trade body before they choose.'],
            ['label' => 'unlikely', 'when' => ['buyers' => $public], 'reason' => 'People who shop for themselves rarely look at a list of members.'],
            ['label' => 'fits', 'when' => [], 'rank' => 81, 'reason' => 'Useful if your buyers ask which body you belong to.'],
        ],
        'winning-back-past-customers' => [
            ['label' => 'later', 'when' => $new, 'reason' => 'Nobody has left yet. Keep a record of who buys, so that you notice.'],
            ['label' => 'fits', 'when' => [], 'rank' => 49, 'reason' => 'They bought before. Find out why they stopped.'],
        ],
    ],

    'by_hand' => [
        'plumbing' => [
            'getting-found-on-google-maps' => 'Somebody with a burst pipe searches for a plumber nearby.',
            'asking-customers-for-introductions' => 'Neighbours and other owners in the building have the same old pipes.',
            'working-with-referral-partners' => 'Tilers, builders and kitchen fitters are asked for a plumber.',
            'winning-customers-on-whatsapp' => 'A photo of the leak tells you what to bring.',
            'visiting-businesses-to-sell' => 'Guest houses, managing agents and shops need a plumber they can call again.',
        ],
        'graphic-design' => [
            'setting-up-a-website-and-online-presence' => 'People want to see your work before they ask what it costs.',
            'working-with-referral-partners' => 'Printers and web developers meet people whose artwork is not ready.',
            'networking-to-find-customers' => 'Owners of new businesses need a designer, and you can meet them at local events.',
            'asking-customers-for-introductions' => 'A client who likes the work knows other owners.',
            'visiting-businesses-to-sell' => 'You can see from the street whose sign or menu needs work.',
        ],
        'small-building' => [
            'working-with-referral-partners' => 'Architects, suppliers and electricians are asked for a builder.',
            'asking-customers-for-introductions' => 'Neighbours watch the work go up. The owner can introduce you.',
            'getting-found-on-google-maps' => 'Photos of finished work and the areas you cover help people decide.',
            'earning-customer-reviews' => 'Building costs a lot, so people look for proof that you finish.',
            'registering-on-the-central-supplier-database' => 'Government buys building work. Check first which registrations it asks for.',
        ],
        'consulting' => [
            'asking-customers-for-introductions' => 'People choose an adviser somebody they trust has used.',
            'networking-to-find-customers' => 'People hear how you think before they hire you.',
            'working-with-referral-partners' => 'Bookkeepers and attorneys see the problems you solve.',
            'setting-up-a-website-and-online-presence' => 'Somebody who was given your name can check who you are.',
            'asking-permission-to-send-marketing-messages' => 'A useful note, for people who agreed to it, keeps your name in mind.',
        ],
        'shop' => $shop, 'clothing-shop' => $shop, 'hardware-store' => $shop, 'spaza-shop' => $shop,
    ],
];
