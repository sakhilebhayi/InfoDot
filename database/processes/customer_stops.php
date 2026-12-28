<?php

/*
 * Customer acquisition C4 (owner brief 2026-12-27): when a way of finding customers did not bring customers, where it stopped and what to do
 * about it. The business's own figures point to a place (App\Services\Journey\CustomerStops), and the business can choose another. The advice
 * says what to look at. It never says that a change will work: InfoDot has no figures for that.
 *
 *   label    how a person chooses it: "What held it back?"
 *   title    what it is called once it is known
 *   about    one or two sentences on what it means
 *   look     what to check, each one thing somebody can do or ask
 *   change   what to change when trying the same way again. One thing, so the next figures say something
 *   read     processes of the library that help with this, by slug
 *   ways     ways of finding customers that avoid this problem, by slug. The ones that suit the business are shown, with its own reasons. [] when it
 *            is too early for another way
 *   spend    false when the other ways must not need a budget
 */

return [
    'few' => [
        'label' => 'We reached too few people',
        'title' => 'Too few people to judge it',
        'about' => 'With this few, one yes or no changes the whole picture. It says little about the way itself.',
        'look' => [
            'Is there a fixed hour for it each week? Without one, other work takes its place.',
            'Do you know where these people are? If not, write down who you will reach before you start again.',
            'Is one step holding you up? Make it smaller, or give it to somebody else.',
        ],
        'change' => 'Keep everything the same and reach more people.',
        'read' => [],
        'ways' => [],
    ],
    'no_answer' => [
        'label' => 'People did not answer',
        'title' => 'People did not answer',
        'about' => 'They never got as far as what you sell. Look at who you chose, your first words and the moment.',
        'look' => [
            'Who: do these people have the problem you solve?',
            'First words: does your first sentence say what is in it for them?',
            'Moment: were they busy? Another day or hour can make a difference.',
            'Leave people who stayed silent alone and choose new ones. Writing again to somebody who did not agree to it can break the law.',
        ],
        'change' => 'Change who you choose, or your first sentence. Not both at once.',
        'read' => ['researching-customers-and-the-market'],
        'ways' => ['getting-found-on-google-maps', 'asking-customers-for-introductions', 'working-with-referral-partners'],
    ],
    'wrong_person' => [
        'label' => 'We spoke to people who do not decide',
        'title' => 'You spoke to people who do not decide',
        'about' => 'They may like it, but they cannot say yes.',
        'look' => [
            'Ask early and politely: “Who else has a say in this?”',
            'Think of your last three customers. Who said yes, and who paid?',
            'Ask the person you know to introduce you to the one who decides.',
        ],
        'change' => 'Choose the same kind of customer, and ask for the person who decides.',
        'read' => ['researching-customers-and-the-market'],
        'ways' => ['asking-customers-for-introductions', 'networking-to-find-customers', 'working-with-referral-partners'],
    ],
    'no_interest' => [
        'label' => 'People answered but did not want it',
        'title' => 'People answered, but did not want it',
        'about' => 'You reached them and they listened. What you offered did not fit them, or they did not see what it does for them.',
        'look' => [
            'What did they say they needed? Use their words, not yours.',
            'Did you offer one clear thing, or everything you do?',
            'Would another kind of customer need this more?',
        ],
        'change' => 'Offer one clear thing to the same people, or the same thing to another kind of customer.',
        'read' => ['defining-what-you-sell-and-to-whom', 'researching-customers-and-the-market'],
        'ways' => ['asking-customers-for-introductions', 'keeping-customers-coming-back', 'collecting-and-acting-on-customer-feedback'],
    ],
    'no_sale' => [
        'label' => 'People were interested but did not buy',
        'title' => 'People were interested, but did not buy',
        'about' => 'Finding them worked. The trouble came after that: the price, trust, how you showed it, or following up.',
        'look' => [
            'Price: did they get a clear price in writing, with what is included?',
            'Trust: could they see finished work, or what other customers say?',
            'Following up: did you contact each of them on the day you agreed?',
            'Ask one of them what held them back. It is the shortest way to know.',
        ],
        'change' => 'Keep the way. Change what happens after somebody shows interest.',
        'read' => ['writing-and-sending-a-quote', 'setting-prices-that-cover-your-costs', 'reviewing-the-sales-pipeline-each-week'],
        'ways' => ['earning-customer-reviews', 'asking-customers-for-introductions', 'keeping-customers-coming-back'],
    ],
    'cost' => [
        'label' => 'It cost too much',
        'title' => 'It cost too much',
        'about' => 'A way can bring customers and still leave you with less than you started with.',
        'look' => [
            'What did most of the money go to? Would a smaller version do the same?',
            'What is left from one new customer after your costs? That is the most you can spend to win one.',
            'Did you pay to reach people who could never have bought?',
        ],
        'change' => 'Do it again with half the money, for the people who answered.',
        'read' => ['setting-prices-that-cover-your-costs'],
        'ways' => ['asking-customers-for-introductions', 'getting-found-on-google-maps', 'earning-customer-reviews'],
        'spend' => false,
    ],
    'time' => [
        'label' => 'It took too much time',
        'title' => 'It took too much time',
        'about' => 'Your hours cost money too, even when nobody sends you a bill for them.',
        'look' => [
            'Which step took the most hours? Can somebody else do that one?',
            'Can you do it in one block, or in one area, instead of here and there?',
            'Did you spend long on people who were never going to buy?',
        ],
        'change' => 'Keep the way and shorten the one step that took the longest.',
        'read' => [],
        'ways' => ['getting-found-on-google-maps', 'working-with-referral-partners', 'earning-customer-reviews'],
    ],
    'kept_up' => [
        'label' => 'We could not keep it up',
        'title' => 'You could not keep it up',
        'about' => 'That happens when a way needs more than you have now. It does not mean that you did it badly.',
        'look' => [
            'Was it too big? Plan half as much and finish it.',
            'Does it suit the person who does it? Somebody else may enjoy it.',
            'Does it have its own hour in the week?',
        ],
        'change' => 'Plan less, and give it a fixed time.',
        'read' => [],
        'ways' => ['getting-found-on-google-maps', 'asking-customers-for-introductions', 'earning-customer-reviews'],
    ],
];
