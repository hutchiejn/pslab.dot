<?php
// Item-related routes for the marketplace

if(env('MARKETPLACE_ON') == 1) {
    Route::name('items.')->prefix('items')->group(function () {
        Route::get('/', 'ItemController@index')->name('index');
        Route::get('preview/{id}', 'ItemController@preview')->name('preview');
        
        Route::name('free.')->prefix('free')->middleware('free_items_login')->group(function () {
            Route::post('download/{id}', 'ItemController@freeDownload')->name('download');
            Route::get('download/{id}/external', 'ItemController@freeExternalDownload')->name('download.external');
        });
        
        Route::middleware(['auth', 'oauth.complete', 'verified', '2fa.verify', 'kyc.required'])->group(function () {
            Route::get('free/license/{id}', 'ItemController@freeLicense')->name('free.license');
            
            Route::name('premium.')->prefix('premium')->middleware(['license:2', 'premium.disable'])->group(function () {
                Route::post('download/{id}', 'ItemController@premiumDownload')->name('download');
                Route::get('download/{id}/external', 'ItemController@premiumExternalDownload')->name('download.external');
                Route::get('license/{id}', 'ItemController@premiumLicense')->name('license');
            });
        });
        
        Route::middleware('item.views')->group(function () {
            // Main item details page route
            Route::get('{slug}/{id}', 'ItemController@view')->name('view');
            Route::post('{slug}/{id}/buy-now', 'ItemController@buyNow')->name('buy-now')->middleware(['auth', 'buy_now.disable']);
            Route::get('{slug}/{id}/changelogs', 'ItemController@changelogs')->name('changelogs')->middleware('item_changelogs.disable');
            
            Route::middleware('item_reviews.disable')->group(function () {
                Route::get('{slug}/{id}/reviews', 'ItemController@reviews')->name('reviews');
                Route::get('{slug}/{id}/reviews/{review_id}', 'ItemController@review')->name('review');
                
                Route::middleware('auth')->group(function () {
                    Route::post('{slug}/{id}/reviews', 'ItemController@reviewsStore')->name('reviews.store');
                    Route::post('{slug}/{id}/reviews/{review_id}/reply', 'ItemController@reviewsReply')->name('reviews.reply');
                });
            });
            
            Route::middleware('item_comments.disable')->group(function () {
                Route::get('{slug}/{id}/comments', 'ItemController@comments')->name('comments');
                Route::get('{slug}/{id}/comments/{comment_id}', 'ItemController@comment')->name('comment');
            });
            
            Route::get('{slug}/{id}/support', 'ItemController@support')->name('support')->middleware(['item_support.disable']);
        });
    });
}