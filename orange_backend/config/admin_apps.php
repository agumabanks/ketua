<?php

// Navigation only: all destination routes retain their existing authorization.
return [
    ['id'=>'workspace','name'=>'Workspace','icon'=>'fas fa-th-large','color'=>'blue','description'=>'Overview and daily review queues','items'=>[
        ['route'=>'index','label'=>'Dashboard'],
    ]],
    ['id'=>'people','name'=>'People','icon'=>'fas fa-users','color'=>'purple','description'=>'Members, profiles and account access','items'=>[
        ['route'=>'users','label'=>'User directory'],
        ['route'=>'users','label'=>'Blocked accounts','query'=>['status'=>'blocked']],
        ['route'=>'addFakeUser','label'=>'Create demo profile'],
    ]],
    ['id'=>'earn','name'=>'Earn','icon'=>'fas fa-wallet','color'=>'green','description'=>'Earner applications, earnings and payouts','items'=>[
        ['route'=>'earnings.applications','label'=>'Earning applications','queue'=>'applications'],
        ['route'=>'earnings.admin','label'=>'Earnings overview'],
        ['route'=>'earnings.admin','label'=>'Release earnings','hash'=>'earnings-release'],
        ['route'=>'earnings.admin','label'=>'Withdrawal requests','hash'=>'withdrawals','queue'=>'withdrawals'],
        ['route'=>'earnings.admin','label'=>'Payout policy','hash'=>'payout-policy'],
        ['route'=>'payments.admin','label'=>'Payments & refunds'],
    ]],
    ['id'=>'premium','name'=>'Premium','icon'=>'fas fa-gem','color'=>'amber','description'=>'Paid content, plans and purchase options','items'=>[
        ['route'=>'premiumCommerce','label'=>'Premium overview'],
        ['route'=>'premiumCommerce','label'=>'Paid content','hash'=>'paid-content'],
        ['route'=>'premiumCommerce','label'=>'Super Like packs','hash'=>'premium-packs'],
        ['route'=>'premiumCommerce','label'=>'Plan allowances','hash'=>'plan-allowances'],
        ['route'=>'premiumCommerce','label'=>'Sponsored cards','hash'=>'sponsored-cards'],
        ['route'=>'planCatalog','label'=>'Plans & currencies'],
        ['route'=>'diamondpacks','label'=>'Coin packs'],
        ['route'=>'gifts','label'=>'Gift catalog'],
    ]],
    ['id'=>'airstay','name'=>'AirStay','icon'=>'fas fa-bed','color'=>'rose','description'=>'Accommodation and guest reservations','items'=>[
        ['route'=>'places.airstay','label'=>'Stay collection'],
        ['route'=>'places.airstay','label'=>'Reservations','hash'=>'reservation-requests'],
        ['route'=>'places.airstay','label'=>'Create a stay','query'=>['create'=>1]],
    ]],
    ['id'=>'places','name'=>'Places & experiences','icon'=>'fas fa-map-marker-alt','color'=>'teal','description'=>'Places, date spots and experiences','items'=>[
        ['route'=>'places.admin','label'=>'All places'],
        ['route'=>'places.admin','label'=>'Reservation desk','hash'=>'reservation-requests'],
        ['route'=>'places.admin','label'=>'Date venues','query'=>['category'=>'date']],
        ['route'=>'places.admin','label'=>'Massage & spa','query'=>['category'=>'spa']],
    ]],
    ['id'=>'experiences','name'=>'Experiences','icon'=>'fas fa-ticket-alt','color'=>'orange','description'=>'Parties, events, tickets and attendees','items'=>[
        ['route'=>'experiences.admin','label'=>'All experiences'],
        ['route'=>'experiences.admin','label'=>'Party tonight','query'=>['category'=>'party']],
        ['route'=>'experiences.admin','label'=>'Events & tickets','query'=>['category'=>'event']],
        ['route'=>'experiences.admin','label'=>'Live events','query'=>['category'=>'live']],
        ['route'=>'experiences.tickets','label'=>'Tickets & attendees'],
    ]],
    ['id'=>'community','name'=>'Community','icon'=>'fas fa-images','color'=>'indigo','description'=>'Posts, stories and live hosting','items'=>[
        ['route'=>'posts','label'=>'Posts'],['route'=>'viewStories','label'=>'Stories'],['route'=>'videos.admin','label'=>'Short video moderation'],
        ['route'=>'liveapplication','label'=>'Live host applications'],['route'=>'lives.moderation','label'=>'Live & discovery moderation'],
        ['route'=>'livehistory','label'=>'Live history'],
        ['route'=>'notifications','label'=>'Notifications'],
    ]],
    ['id'=>'safety','name'=>'Trust & safety','icon'=>'fas fa-shield-alt','color'=>'blue','description'=>'Moderation and identity review','items'=>[
        ['route'=>'report','label'=>'Reports'],['route'=>'verificationrequests','label'=>'Identity verification'],
        ['route'=>'dataDeletion.admin','label'=>'Deletion requests','queue'=>'deletions'],
    ]],
    ['id'=>'discovery','name'=>'Discovery','icon'=>'fas fa-compass','color'=>'orange','description'=>'Onboarding and profile catalogs','items'=>[
        ['route'=>'onboarding','label'=>'Onboarding'],['route'=>'interest','label'=>'Interests'],
        ['route'=>'relationshipGoals','label'=>'Relationship goals'],['route'=>'religions','label'=>'Religions'],['route'=>'languages','label'=>'Languages'],
    ]],
    ['id'=>'settings','name'=>'Administration','icon'=>'fas fa-cog','color'=>'slate','description'=>'Settings, audit history and policies','items'=>[
        ['route'=>'setting','label'=>'Settings'],['route'=>'setting.control','label'=>'System control center'],['route'=>'adminActivityLog.index','label'=>'Activity log'],
        ['route'=>'redeemrequests','label'=>'Legacy coin requests'],
        ['route'=>'viewPrivacy','label'=>'Privacy policy'],['route'=>'viewTerms','label'=>'Terms of use'],
    ]],
];
