<?php

/*
 * Guided onboarding G1: the kinds of business a person can say theirs is, in their own words. The journey reads this file to leave out what
 * does not apply and to put a business's own process first.
 *
 * On screen this is "kind of business". "Business type" already means the legal form (company, sole proprietor), and that stays.
 *
 *   name      what a person reads and picks
 *   industry  a key of config/industries.php, or null when none fits. It fills the industry of a business that has not given one
 *   words     other words people use for it, for the search
 *   question  the library answer about starting one (its key), or null
 *   traits    what is true of the usual business of this kind. Everything not listed is not usual:
 *               stock      it sells goods it keeps
 *               premises   customers or staff come to a place of its own; without it the business can be run from home
 *               jobs       it works job by job: a booking, a call-out, a project
 *               equipment  the work stops when a machine, vehicle or tool stops
 *               food       it prepares or sells food
 *   start     its own process for starting, in the library; run: its own process for the everyday work
 *
 * What a business says about itself always comes before a trait. The five trades of database/skills/catalogue.php are added by
 * App\Support\BusinessKinds with the words already written there, so only their traits are here.
 */
return [
    'kinds' => [
        // Shops
        'shop' => ['name' => 'Shop', 'industry' => 'retail', 'words' => ['store', 'retail shop', 'gift shop'], 'question' => null, 'traits' => ['stock', 'premises']],
        'spaza-shop' => ['name' => 'Spaza, tuck shop or convenience store', 'industry' => 'retail', 'words' => ['spaza', 'tuck shop', 'tuckshop', 'house shop', 'general dealer', 'grocery'], 'question' => 'how-to-start-a-spaza-shop-or-tuck-shop', 'traits' => ['stock', 'premises', 'food']],
        'clothing-shop' => ['name' => 'Clothing shop or boutique', 'industry' => 'retail', 'words' => ['clothes', 'fashion shop', 'boutique', 'shoes'], 'question' => 'how-to-start-a-clothing-shop-or-boutique', 'traits' => ['stock', 'premises']],
        'hardware-store' => ['name' => 'Hardware store', 'industry' => 'retail', 'words' => ['tools', 'paint shop', 'building supplies'], 'question' => 'how-to-start-a-hardware-store', 'traits' => ['stock', 'premises']],
        'online-shop' => ['name' => 'Online shop', 'industry' => 'retail', 'words' => ['e-commerce', 'ecommerce', 'selling online', 'web shop'], 'question' => 'how-to-start-an-online-shop', 'traits' => ['stock']],

        // Food
        'restaurant' => ['name' => 'Restaurant or takeaway', 'industry' => 'hospitality', 'words' => ['cafe', 'coffee shop', 'fast food', 'kitchen', 'eatery', 'chisanyama'], 'question' => 'how-to-start-a-small-takeaway-or-restaurant', 'traits' => ['stock', 'premises', 'equipment', 'food']],
        'bakery' => ['name' => 'Bakery', 'industry' => 'hospitality', 'words' => ['baker', 'baking', 'cakes', 'bread', 'confectionery'], 'question' => 'how-to-start-a-bakery', 'traits' => ['stock', 'premises', 'equipment', 'food']],
        'catering' => ['name' => 'Catering', 'industry' => 'hospitality', 'words' => ['caterer', 'cooking for events', 'function food'], 'question' => 'how-to-start-a-catering-business', 'traits' => ['jobs', 'equipment', 'food']],
        'food-truck' => ['name' => 'Food truck or food stall', 'industry' => 'hospitality', 'words' => ['mobile food', 'street food', 'food trailer', 'market stall'], 'question' => 'how-to-start-a-food-truck-or-mobile-food-stall', 'traits' => ['stock', 'equipment', 'food']],
        'guest-house' => ['name' => 'Guest house or B&B', 'industry' => 'hospitality', 'words' => ['bed and breakfast', 'bnb', 'accommodation', 'lodge', 'rooms'], 'question' => 'how-to-start-a-guest-house-or-bnb', 'traits' => ['premises']],

        // Building and repairs
        'renovations' => ['name' => 'Home renovations', 'industry' => 'construction', 'words' => ['renovator', 'alterations', 'home improvements'], 'question' => 'how-to-start-a-home-renovation-business-that-uses-subcontractors', 'traits' => ['jobs', 'equipment']],
        'handyman' => ['name' => 'Handyman or home maintenance', 'industry' => 'construction', 'words' => ['odd jobs', 'repairs at home', 'maintenance'], 'question' => 'how-to-start-a-handyman-or-home-maintenance-business', 'traits' => ['jobs', 'equipment']],

        // Services to homes and people
        'cleaning' => ['name' => 'Cleaning', 'industry' => 'general', 'words' => ['cleaner', 'office cleaning', 'carpet cleaning', 'domestic cleaning'], 'question' => 'how-to-start-a-cleaning-business', 'traits' => ['jobs', 'equipment']],
        'garden-service' => ['name' => 'Garden service', 'industry' => 'general', 'words' => ['gardener', 'lawn', 'grass cutting', 'garden'], 'question' => 'how-to-start-a-garden-service-business', 'traits' => ['jobs', 'equipment']],
        'hair-salon' => ['name' => 'Hair salon or barbershop', 'industry' => 'healthcare', 'words' => ['salon', 'hairdresser', 'barber', 'braiding', 'hair', 'beauty salon'], 'question' => 'how-to-start-a-hair-salon-or-barbershop', 'traits' => ['premises', 'jobs', 'equipment']],
        'tutoring' => ['name' => 'Tutoring', 'industry' => 'general', 'words' => ['tutor', 'teacher', 'lessons', 'maths', 'extra classes'], 'question' => 'how-to-start-a-tutoring-business', 'traits' => ['jobs']],
        'car-wash' => ['name' => 'Car wash', 'industry' => 'general', 'words' => ['carwash', 'valet', 'car cleaning'], 'question' => 'how-to-start-a-car-wash', 'traits' => ['premises', 'jobs', 'equipment']],
        'mobile-mechanic' => ['name' => 'Mobile mechanic', 'industry' => 'general', 'words' => ['mechanic who travels', 'car repairs at home', 'roadside repairs'], 'question' => 'how-to-start-a-mobile-mechanic-business', 'traits' => ['jobs', 'equipment']],
        'phone-repair' => ['name' => 'Phone and computer repair', 'industry' => 'technology', 'words' => ['cellphone repair', 'phones', 'laptop repair', 'screens'], 'question' => 'how-to-start-a-phone-and-computer-repair-business', 'traits' => ['stock', 'premises', 'jobs', 'equipment']],
        'event-planning' => ['name' => 'Events and wedding planning', 'industry' => 'general', 'words' => ['event planner', 'weddings', 'wedding planner', 'functions', 'decor'], 'question' => 'how-to-start-an-events-or-wedding-planning-business', 'traits' => ['jobs']],

        // Transport
        'courier' => ['name' => 'Delivery or courier', 'industry' => 'logistics', 'words' => ['deliveries', 'driver', 'parcels', 'motorbike delivery'], 'question' => 'how-to-start-a-delivery-or-courier-business', 'traits' => ['jobs', 'equipment']],
        'trucking' => ['name' => 'Trucking or freight', 'industry' => 'logistics', 'words' => ['trucks', 'haulage', 'transport', 'freight'], 'question' => 'how-to-start-a-trucking-or-freight-business', 'traits' => ['jobs', 'equipment']],

        // Professional and office work
        'consulting' => ['name' => 'Consulting', 'industry' => 'professional', 'words' => ['consultant', 'business advice', 'adviser', 'advisor', 'freelancer', 'coach'], 'question' => null, 'traits' => ['jobs']],
        'bookkeeping' => ['name' => 'Bookkeeping or accounting', 'industry' => 'finance', 'words' => ['bookkeeper', 'accountant', 'tax returns', 'payroll service'], 'question' => 'how-to-start-a-bookkeeping-or-accounting-practice', 'traits' => ['jobs']],
        'it-support' => ['name' => 'IT support', 'industry' => 'technology', 'words' => ['computer support', 'it technician', 'helpdesk'], 'question' => 'how-to-start-an-it-support-business', 'traits' => ['jobs', 'equipment']],
        'web-design' => ['name' => 'Web design', 'industry' => 'technology', 'words' => ['websites', 'web designer', 'web developer'], 'question' => 'how-to-start-a-web-design-business', 'traits' => ['jobs']],
        'software' => ['name' => 'Software or app business', 'industry' => 'technology', 'words' => ['apps', 'software developer', 'programmer', 'startup', 'saas'], 'question' => 'how-to-start-a-software-or-app-business', 'traits' => ['jobs']],

        // Farming
        'poultry' => ['name' => 'Poultry farming', 'industry' => 'agriculture', 'words' => ['chickens', 'eggs', 'broilers', 'layers'], 'question' => 'how-to-start-a-small-poultry-business', 'traits' => ['stock', 'premises', 'equipment']],
        'vegetable-farm' => ['name' => 'Vegetable farming', 'industry' => 'agriculture', 'words' => ['vegetables', 'crops', 'farmer', 'spinach', 'farm'], 'question' => 'how-to-start-a-vegetable-farm', 'traits' => ['stock', 'premises', 'equipment']],

        // Entertainment and creative industries: each has its own process in the library.
        'film-and-tv-production' => ['name' => 'Film and TV production company', 'start' => 'starting-a-film-and-tv-production-company', 'words' => ['movies', 'films', 'producer'], 'traits' => ['jobs', 'equipment']],
        'video-production' => ['name' => 'Video production', 'start' => 'starting-a-video-production-business', 'words' => ['videographer', 'videos', 'filming'], 'traits' => ['jobs', 'equipment']],
        'post-production' => ['name' => 'Post-production and editing', 'start' => 'starting-a-post-production-and-editing-business', 'words' => ['video editor', 'editing'], 'traits' => ['jobs', 'equipment']],
        'animation-studio' => ['name' => 'Animation and visual effects studio', 'start' => 'starting-an-animation-and-visual-effects-studio', 'words' => ['animator', 'cartoons', 'vfx'], 'traits' => ['jobs', 'equipment']],
        'film-equipment-rental' => ['name' => 'Film equipment rental', 'start' => 'starting-a-film-equipment-rental-business', 'words' => ['camera hire', 'camera rental'], 'traits' => ['premises', 'jobs', 'equipment']],
        'screenwriting' => ['name' => 'Screenwriting', 'start' => 'starting-a-screenwriting-business', 'words' => ['scriptwriter', 'scripts', 'screenwriter'], 'traits' => ['jobs']],
        'casting-agency' => ['name' => 'Casting agency', 'start' => 'starting-a-casting-agency', 'words' => ['casting', 'auditions'], 'traits' => ['jobs']],
        'film-locations' => ['name' => 'Film location services', 'start' => 'starting-a-film-location-services-business', 'words' => ['location scout', 'film locations'], 'traits' => ['jobs']],
        'cinema' => ['name' => 'Independent cinema or film screenings', 'start' => 'starting-an-independent-cinema-or-film-screening-business', 'words' => ['cinema', 'movie theatre'], 'traits' => ['premises', 'equipment']],
        'subtitling-and-dubbing' => ['name' => 'Subtitling, dubbing and audiobooks', 'start' => 'starting-a-subtitling-dubbing-and-audiobook-business', 'words' => ['subtitles', 'dubbing', 'audiobooks'], 'traits' => ['jobs', 'equipment']],
        'documentaries' => ['name' => 'Documentaries and short films', 'start' => 'making-documentaries-and-short-films', 'words' => ['documentary maker', 'short films'], 'traits' => ['jobs', 'equipment']],
        'record-label' => ['name' => 'Independent record label', 'start' => 'starting-an-independent-record-label', 'words' => ['label', 'records'], 'traits' => ['jobs']],
        'recording-studio' => ['name' => 'Music recording studio', 'start' => 'starting-a-music-recording-studio', 'words' => ['studio', 'recording', 'music producer', 'sound engineer'], 'traits' => ['premises', 'jobs', 'equipment']],
        'musician' => ['name' => 'Musician earning from your own music', 'start' => 'earning-from-your-own-music', 'words' => ['singer', 'artist', 'band', 'rapper', 'songs', 'guitar'], 'traits' => ['jobs', 'equipment']],
        'artist-management' => ['name' => 'Artist management and bookings', 'start' => 'starting-an-artist-management-and-booking-agency', 'words' => ['artist manager', 'booking agent'], 'traits' => ['jobs']],
        'dj' => ['name' => 'DJ', 'start' => 'starting-a-dj-business', 'words' => ['deejay', 'mixing', 'party music'], 'traits' => ['jobs', 'equipment']],
        'music-school' => ['name' => 'Music school or music teaching', 'start' => 'starting-a-music-school-or-teaching-business', 'words' => ['music teacher', 'piano lessons', 'guitar lessons'], 'traits' => ['premises', 'jobs', 'equipment']],
        'music-publishing' => ['name' => 'Music publishing and licensing', 'start' => 'starting-a-music-publishing-and-licensing-business', 'words' => ['music rights', 'royalties'], 'traits' => ['jobs']],
        'entertainment-merchandise' => ['name' => 'Entertainment merchandise', 'start' => 'starting-an-entertainment-merchandise-business', 'words' => ['merch', 't-shirts', 'fan goods'], 'traits' => ['stock']],
        'podcasting' => ['name' => 'Podcast', 'start' => 'starting-a-podcast-business', 'words' => ['podcaster', 'podcasting'], 'traits' => ['jobs', 'equipment']],
        'online-radio' => ['name' => 'Online radio station', 'start' => 'starting-an-online-radio-station', 'words' => ['radio', 'broadcasting'], 'traits' => ['equipment']],
        'advertising-agency' => ['name' => 'Advertising or creative agency', 'start' => 'starting-an-advertising-or-creative-agency', 'words' => ['advertising', 'adverts', 'creative agency', 'marketing agency'], 'traits' => ['jobs']],
        'outdoor-advertising' => ['name' => 'Outdoor advertising', 'start' => 'starting-an-outdoor-advertising-business', 'words' => ['billboards', 'signs'], 'traits' => ['jobs', 'equipment']],
        'graphic-design' => ['name' => 'Graphic design studio', 'start' => 'starting-a-graphic-design-studio', 'words' => ['graphic designer', 'logos', 'flyers'], 'traits' => ['jobs']],
        'social-media-management' => ['name' => 'Social media management', 'start' => 'starting-a-social-media-management-business', 'words' => ['social media manager', 'facebook pages', 'instagram'], 'traits' => ['jobs']],
        'public-relations' => ['name' => 'Public relations agency', 'start' => 'starting-a-public-relations-agency', 'words' => ['pr', 'publicist', 'publicity'], 'traits' => ['jobs']],
        'photography' => ['name' => 'Commercial photography', 'start' => 'starting-a-commercial-photography-business', 'words' => ['photographer', 'photos', 'photo shoots'], 'traits' => ['jobs', 'equipment']],
        'brand-activations' => ['name' => 'Brand activations and experiential marketing', 'start' => 'starting-a-brand-activation-and-experiential-marketing-business', 'words' => ['promotions', 'promoters', 'activations'], 'traits' => ['jobs', 'equipment']],
        'media-buying' => ['name' => 'Media planning and buying', 'start' => 'starting-a-media-planning-and-buying-business', 'words' => ['media buyer', 'media planner'], 'traits' => ['jobs']],
        'event-management' => ['name' => 'Event management company', 'start' => 'starting-an-event-management-company', 'words' => ['event organiser', 'conferences', 'corporate events'], 'traits' => ['jobs']],
        'concert-promotion' => ['name' => 'Concert or festival promotion', 'start' => 'promoting-a-concert-or-festival', 'words' => ['promoter', 'concerts', 'festivals'], 'traits' => ['jobs']],
        'stage-sound-and-lighting' => ['name' => 'Stage, sound and lighting', 'start' => 'starting-a-stage-sound-and-lighting-business', 'words' => ['sound hire', 'pa system', 'stage hire', 'lighting hire'], 'traits' => ['premises', 'jobs', 'equipment']],
        'exhibitions' => ['name' => 'Exhibitions and trade shows', 'start' => 'producing-exhibitions-and-trade-shows', 'words' => ['expo', 'trade shows'], 'traits' => ['jobs']],
        'event-ticketing' => ['name' => 'Event ticketing', 'start' => 'starting-an-event-ticketing-business', 'words' => ['tickets', 'ticket sales'], 'traits' => ['jobs']],
        'nightclub-or-venue' => ['name' => 'Live venue or nightclub', 'start' => 'starting-a-live-entertainment-venue-or-nightclub', 'words' => ['club', 'nightclub', 'lounge', 'venue'], 'traits' => ['stock', 'premises', 'equipment']],
        'corporate-entertainment' => ['name' => 'Wedding and corporate entertainment', 'start' => 'starting-a-wedding-and-corporate-entertainment-business', 'words' => ['entertainers', 'wedding band', 'mc'], 'traits' => ['jobs', 'equipment']],
        'sports-events' => ['name' => 'Sports entertainment events', 'start' => 'organising-sports-entertainment-events', 'words' => ['tournaments', 'races', 'boxing'], 'traits' => ['jobs']],
        'voice-over' => ['name' => 'Voice-over', 'start' => 'starting-a-voice-over-business', 'words' => ['voice artist', 'narration'], 'traits' => ['jobs', 'equipment']],
        'theatre-production' => ['name' => 'Theatre production', 'start' => 'producing-a-theatre-show', 'words' => ['theatre', 'plays', 'drama'], 'traits' => ['jobs']],
        'stand-up-comedy' => ['name' => 'Stand-up comedy', 'start' => 'starting-a-stand-up-comedy-business', 'words' => ['comedian', 'comedy'], 'traits' => ['jobs']],
        'talent-and-modelling-agency' => ['name' => 'Talent and modelling agency', 'start' => 'starting-a-talent-and-modelling-agency', 'words' => ['models', 'modelling', 'actors', 'talent agent'], 'traits' => ['jobs']],
        'dance-school' => ['name' => 'Dance or performing arts school', 'start' => 'starting-a-dance-or-performing-arts-school', 'words' => ['dance teacher', 'dancing', 'dance studio'], 'traits' => ['premises', 'jobs']],
        'content-creator' => ['name' => 'Content creator', 'start' => 'starting-a-content-creator-business', 'words' => ['youtuber', 'tiktok', 'influencer', 'blogger'], 'traits' => ['jobs', 'equipment']],
        'influencer-agency' => ['name' => 'Influencer marketing agency', 'start' => 'starting-an-influencer-marketing-and-creator-management-agency', 'words' => ['creator management', 'managing influencers'], 'traits' => ['jobs']],
        'online-publication' => ['name' => 'Online publication or magazine', 'start' => 'starting-an-online-publication-or-magazine', 'words' => ['magazine', 'news site', 'journalist'], 'traits' => []],
        'online-courses' => ['name' => 'Online courses and workshops', 'start' => 'starting-an-online-course-and-workshop-business', 'words' => ['course creator', 'workshops', 'training online'], 'traits' => []],
        'live-streaming' => ['name' => 'Live streaming production', 'start' => 'starting-a-live-streaming-production-business', 'words' => ['streaming', 'live stream'], 'traits' => ['jobs', 'equipment']],
        'video-games' => ['name' => 'Video game studio', 'start' => 'starting-a-video-game-studio', 'words' => ['game developer', 'games'], 'traits' => ['equipment']],
        'esports' => ['name' => 'Esports events and players', 'start' => 'starting-an-esports-events-and-player-management-business', 'words' => ['esports', 'gaming tournaments'], 'traits' => ['jobs', 'equipment']],
        'gaming-lounge' => ['name' => 'Gaming lounge or VR arcade', 'start' => 'starting-a-gaming-lounge-or-vr-arcade', 'words' => ['arcade', 'gaming centre', 'internet gaming'], 'traits' => ['premises', 'equipment']],
        'virtual-reality' => ['name' => 'Virtual and augmented reality studio', 'start' => 'starting-a-virtual-and-augmented-reality-studio', 'words' => ['vr', 'ar', '3d'], 'traits' => ['jobs', 'equipment']],
        'game-testing' => ['name' => 'Game testing and localisation', 'start' => 'starting-a-game-testing-and-localisation-business', 'words' => ['game tester', 'localisation'], 'traits' => ['jobs', 'equipment']],
        'fashion-label' => ['name' => 'Fashion label', 'start' => 'starting-a-fashion-label', 'words' => ['fashion designer', 'clothing brand', 'clothing line', 'streetwear'], 'traits' => ['stock', 'equipment']],
        'fashion-shows' => ['name' => 'Fashion shows and pageants', 'start' => 'producing-fashion-shows-and-pageants', 'words' => ['pageant', 'fashion show', 'runway'], 'traits' => ['jobs']],
        'makeup-and-hair' => ['name' => 'Makeup, hair and special effects', 'start' => 'starting-a-makeup-hair-and-special-effects-business', 'words' => ['makeup artist', 'make-up', 'prosthetics'], 'traits' => ['jobs', 'equipment']],
        'costume-hire' => ['name' => 'Costume and wardrobe hire', 'start' => 'starting-a-costume-and-wardrobe-hire-business', 'words' => ['costumes', 'wardrobe'], 'traits' => ['premises', 'jobs']],
        'book-publishing' => ['name' => 'Book publishing', 'start' => 'starting-a-book-publishing-business', 'words' => ['publisher', 'books', 'author'], 'traits' => ['stock']],
        'literary-agency' => ['name' => 'Literary agency', 'start' => 'starting-a-literary-agency', 'words' => ['literary agent', 'representing authors'], 'traits' => ['jobs']],
        'heritage-and-art' => ['name' => 'Cultural heritage and art experiences', 'start' => 'starting-a-cultural-heritage-and-art-experience-business', 'words' => ['art gallery', 'culture', 'heritage tours', 'craft'], 'traits' => ['jobs']],
    ],

    // The trades of the skills catalogue, by their key there: what is usual, and the industry of the business profile.
    // `replaces` names the general kind it takes the place of.
    'trades' => [
        'electrical-contracting' => ['industry' => 'construction', 'words' => ['electrician', 'electrical', 'wiring'], 'traits' => ['jobs', 'equipment']],
        'network-installation' => ['industry' => 'technology', 'words' => ['network installer', 'wifi', 'cabling'], 'traits' => ['jobs', 'equipment']],
        'cctv-and-access-control' => ['industry' => 'technology', 'words' => ['cameras', 'cctv', 'alarms', 'security systems'], 'traits' => ['jobs', 'equipment']],
        'motor-workshop' => ['industry' => 'general', 'words' => ['mechanic', 'garage', 'car repairs', 'car service'], 'traits' => ['premises', 'jobs', 'equipment']],
        'furniture-making' => ['industry' => 'manufacturing', 'words' => ['carpenter', 'furniture', 'joinery', 'woodwork', 'cupboards'], 'traits' => ['premises', 'jobs', 'equipment']],
        'plumbing' => ['industry' => 'construction', 'words' => ['plumber', 'geysers', 'drains', 'pipes', 'leaks'], 'traits' => ['jobs', 'equipment']],
        'small-building' => ['industry' => 'construction', 'words' => ['builder', 'building contractor', 'building', 'construction', 'bricklayer', 'houses'], 'question' => 'how-to-start-a-building-or-construction-business', 'traits' => ['jobs', 'equipment']],
        'roofing' => ['industry' => 'construction', 'words' => ['roofer', 'roofs'], 'traits' => ['jobs', 'equipment']],
        'waterproofing' => ['industry' => 'construction', 'words' => ['damp proofing', 'leaking roofs'], 'traits' => ['jobs', 'equipment']],
        'painting' => ['industry' => 'construction', 'words' => ['painter', 'house painting', 'painting contractor'], 'question' => 'how-to-start-a-painting-contractor-business', 'traits' => ['jobs', 'equipment']],
        'tiling' => ['industry' => 'construction', 'words' => ['tiler', 'tiles', 'floors', 'flooring'], 'traits' => ['jobs', 'equipment']],
        'ceilings-and-drywall' => ['industry' => 'construction', 'words' => ['ceilings', 'drywall', 'partitions'], 'traits' => ['jobs', 'equipment']],
        'paving-and-landscaping' => ['industry' => 'construction', 'words' => ['paving', 'landscaper', 'landscaping'], 'question' => 'how-to-start-a-landscaping-and-paving-business', 'traits' => ['jobs', 'equipment']],
        'welding-and-steelwork' => ['industry' => 'manufacturing', 'words' => ['welder', 'steel', 'gates', 'burglar bars'], 'traits' => ['premises', 'jobs', 'equipment']],
        'aluminium-and-glass' => ['industry' => 'manufacturing', 'words' => ['glazier', 'windows', 'glass', 'shower doors'], 'traits' => ['premises', 'jobs', 'equipment']],
        // Added with the electrical and technical trades. One that is not in the catalogue yet is left out until it is.
        'solar-and-inverters' => ['industry' => 'construction', 'words' => ['solar', 'inverters', 'solar panels', 'backup power'], 'traits' => ['jobs', 'equipment']],
        'generators' => ['industry' => 'general', 'words' => ['generator repair', 'diesel mechanic'], 'traits' => ['jobs', 'equipment']],
        'air-conditioning-and-refrigeration' => ['industry' => 'construction', 'words' => ['aircon', 'air conditioners', 'fridges', 'cold rooms'], 'traits' => ['jobs', 'equipment']],
        'appliance-repairs' => ['industry' => 'general', 'words' => ['washing machines', 'stoves', 'appliances'], 'traits' => ['jobs', 'equipment']],
        'motor-and-pump-repairs' => ['industry' => 'general', 'words' => ['pumps', 'motor rewinding', 'electric motors'], 'traits' => ['premises', 'jobs', 'equipment']],
        'automation-and-control' => ['industry' => 'technology', 'words' => ['plc', 'control panels'], 'traits' => ['jobs', 'equipment']],
        'gas-installation' => ['industry' => 'construction', 'words' => ['gas fitter', 'gas stoves', 'lpg'], 'traits' => ['jobs', 'equipment']],
        'phone-and-computer-repairs' => ['industry' => 'technology', 'words' => ['cellphone repair', 'phones', 'laptop repair', 'screens'], 'question' => 'how-to-start-a-phone-and-computer-repair-business', 'replaces' => 'phone-repair', 'traits' => ['stock', 'premises', 'jobs', 'equipment']],
        'fibre-installation' => ['industry' => 'technology', 'words' => ['fibre', 'splicing'], 'traits' => ['jobs', 'equipment']],
        'electric-fences-and-gate-motors' => ['industry' => 'construction', 'words' => ['electric fence', 'gate motors', 'gate automation'], 'traits' => ['jobs', 'equipment']],
    ],
];
