<?php

/*
 * The share picture of each platform that signs people in through InfoDot, and the words on it (its alternative text). The
 * picture itself stays on the platform's own site, at images/share-<key>.png, the same one its front page shows, so there
 * is one copy to keep right. A platform that is not listed has no picture and its sign-in link keeps InfoDot's.
 * Chats keep the picture they fetched for an address: a new design gets a new file name on the platform AND here ('file').
 */
return [
    'agents' => ['alt' => 'Dot.Agents: Agents that stop and ask.'],
    'analytics' => ['alt' => 'Dot.Analytics: Business figures that show their working.'],
    'assets' => ['alt' => 'Dot.Assets: Know what you own, where it is, and who answers for it.'],
    'auction' => ['alt' => 'Dot.Auction: Bid on lots until the hammer falls.'],
    'central' => ['alt' => 'Dot.Central: The control room for a mining shift.'],
    'charts' => ['alt' => 'Dot.Charts: Every chart has a signal.'],
    'design' => ['alt' => 'Dot.Design: Your ideas. Beautifully designed.'],
    'docs' => ['alt' => 'Dot.docs: Every edit, seen live. Every version, kept.'],
    'ehail' => ['alt' => 'Dot.Ehail: See the fare before you ride'],
    'emall' => ['alt' => 'Dot.Emall: A marketplace for South African sellers'],
    'engage' => ['alt' => 'Dot.Engage: Agree it in one place.'],
    'files' => ['alt' => 'Dot.Files: Open the folder. Find the file.'],
    'finance' => ['alt' => 'Dot.Finance: Every figure traces back to its entries.'],
    'forms' => ['alt' => 'Dot.Forms: Build the form. Skip the spreadsheet.'],
    'hr' => ['alt' => 'Dot.HR: The register for everyone who works here.'],
    'memory' => ['alt' => "Dot.Memory: We store the memory. We don't read it."],
    'mines' => ['alt' => 'Dot.Mines: Run the pit. Not the paperwork.'],
    'notify' => ['alt' => 'Dot.Notify: Every channel. One place it lands.'],
    'press' => ['alt' => 'Dot.Press: Presentations built as a line of claims'],
    'projects' => ['alt' => 'Dot.Projects: Plan the work. See it through.'],
    'pulse' => ['alt' => 'Dot.Pulse: Say what you want.'],
    'sheet' => ['alt' => 'Dot.Sheet: Row by row. Together.'],
    'tasks' => ['alt' => 'Dot.Tasks: Work you can move by hand.'],
    'tutor' => ['alt' => "Dot.Tutor: Tell us what you're stuck on"],
];
