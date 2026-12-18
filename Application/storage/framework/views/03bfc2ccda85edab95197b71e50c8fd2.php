
<div class="testimonials-section">
    <div class="container">
        <div class="text-center mb-5">
            <div class="testimonials-badge mb-3">
                <span class="badge bg-purple-light text-purple px-3 py-2">
                    <?php echo e(lang('#1 TradingView marketplace | ★★★★★ 4.88/5 stars | Trusted by 1,000+ traders')); ?>

                </span>
            </div>
            <h2 class="testimonials-title mb-3"><?php echo e(lang('Loved by traders from all over the world')); ?></h2>
        </div>

        <div class="row g-4">
            
            <div class="col-12 col-lg-5">
                <div class="testimonial-video-card h-100">
                    <div class="video-badge">
                        <i class="fa-solid fa-play-circle"></i>
                    </div>
                    <div class="testimonial-video-wrapper h-100">
                        <?php
                            // Manual YouTube video URL - Replace with your actual video URL
                            $videoUrl = 'https://www.youtube.com/watch?v=slva-QsmjL4';
                            
                            // Extract YouTube video ID
                            preg_match('/(?:youtube\.com\/(?:[^\/]+\/.+\/|(?:v|e(?:mbed)?)\/|.*[?&]v=)|youtu\.be\/)([^"&?\/\s]{11})/', $videoUrl, $matches);
                            $videoId = $matches[1] ?? 'dQw4w9WgXcQ'; // Fallback video ID
                            
                            // Generate embed URL
                            $embedUrl = "https://www.youtube.com/embed/{$videoId}?rel=0&modestbranding=1&autohide=1&showinfo=0";
                        ?>
                        
                        <iframe 
                            class="testimonial-video-player" 
                            src="<?php echo e($embedUrl); ?>" 
                            title="Customer Testimonial Video" 
                            frameborder="0" 
                            allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" 
                            allowfullscreen>
                        </iframe>
                        
                        <!-- Enhanced Glow Effect -->
                        <div class="testimonial-video-glow"></div>
                    </div>
                </div>
            </div>

            
            <div class="col-12 col-lg-7">
                <div class="testimonial-text-card">
                    <div class="testimonial-quote mb-3">
                        <h3 class="h4"><?php echo e(lang('"My account has grown by 150% and I\'m planning to invest more!"')); ?></h3>
                    </div>
                    
                    <div class="testimonial-highlights mb-3">
                        <div class="highlight-badge">
                            <i class="fa-solid fa-chart-line text-success"></i>
                            <span><?php echo e(lang('150%+ Profits')); ?></span>
                        </div>
                        <div class="highlight-badge">
                            <i class="fa-solid fa-trophy text-warning"></i>
                            <span><?php echo e(lang('Gold Digger Strategy')); ?></span>
                        </div>
                    </div>
                    
                    <div class="testimonial-content">
                        <p class="text-muted">
                            <?php echo e(lang('"I\'ve been using Pineindicators strategies for the past three months, and my account has grown by 150%. Personally, I really like the Gold Digger strategy. I\'ve backtested it over the past 10 years, and it has consistently delivered strong results. The support team is always responsive when I have questions. Highly recommended for anyone getting started!"')); ?>

                        </p>
                    </div>
                </div>
            </div>
        </div>

        
        <div class="reviews-carousel mt-5">
            <div class="swiper testimonials-swiper">
                <div class="swiper-wrapper">
                    
                    <div class="swiper-slide">
                        <div class="review-card">
                            <div class="review-stars mb-2">
                                <i class="fa-solid fa-star text-warning"></i>
                                <i class="fa-solid fa-star text-warning"></i>
                                <i class="fa-solid fa-star text-warning"></i>
                                <i class="fa-solid fa-star text-warning"></i>
                                <i class="fa-solid fa-star text-warning"></i>
                                <span class="ms-2 text-muted">5/5 <?php echo e(lang('stars')); ?></span>
                            </div>
                            <p class="review-text">
                                <?php echo e(lang('"These trading strategies are exceptionally good! If you understand a bit about trading, you know that a win rate of 60% is already very good. But these guys provide strategies with 80% win rate. Just phenomenal!"')); ?>

                            </p>
                            <div class="review-author">
                                <img src="<?php echo e(asset('images/avatars/default.png')); ?>" alt="Zhang Jie" class="author-avatar">
                                <span class="author-name">Zhang Jie</span>
                            </div>
                        </div>
                    </div>

                    
                    <div class="swiper-slide">
                        <div class="review-card">
                            <div class="review-stars mb-2">
                                <i class="fa-solid fa-star text-warning"></i>
                                <i class="fa-solid fa-star text-warning"></i>
                                <i class="fa-solid fa-star text-warning"></i>
                                <i class="fa-solid fa-star text-warning"></i>
                                <i class="fa-solid fa-star text-warning"></i>
                                <span class="ms-2 text-muted">5/5 <?php echo e(lang('stars')); ?></span>
                            </div>
                            <p class="review-text">
                                <?php echo e(lang('"As a beginner in trading, Pine Indicators made the entry in trading so much easier for me. Their indicators are straightforward to use, and the support team is always responsive when I have questions. Highly recommended for anyone getting started!"')); ?>

                            </p>
                            <div class="review-author">
                                <img src="<?php echo e(asset('images/avatars/default.png')); ?>" alt="John Andersson" class="author-avatar">
                                <span class="author-name">John Andersson</span>
                            </div>
                        </div>
                    </div>

                    
                    <div class="swiper-slide">
                        <div class="review-card">
                            <div class="review-stars mb-2">
                                <i class="fa-solid fa-star text-warning"></i>
                                <i class="fa-solid fa-star text-warning"></i>
                                <i class="fa-solid fa-star text-warning"></i>
                                <i class="fa-solid fa-star text-warning"></i>
                                <i class="fa-solid fa-star text-warning"></i>
                                <span class="ms-2 text-muted">5/5 <?php echo e(lang('stars')); ?></span>
                            </div>
                            <p class="review-text">
                                <?php echo e(lang('"Before discovering pineindicators I was struggling to become profitable, because I hadn\'t had a reliable strategy. But the strategies I\'ve found on this platform gave me confidence in my trading with almost always perfect entries (and exits). They are affordable and even offer free testing, so why not give it a try?"')); ?>

                            </p>
                            <div class="review-author">
                                <img src="<?php echo e(asset('images/avatars/default.png')); ?>" alt="Peter M." class="author-avatar">
                                <span class="author-name">Peter M.</span>
                            </div>
                        </div>
                    </div>
                </div>
                
                
                <div class="swiper-pagination"></div>
            </div>
        </div>

        
        <div class="testimonials-disclaimer text-center mt-4">
            <p class="text-muted small">
                <i class="fa-solid fa-info-circle me-1"></i>
                <?php echo e(lang('Testimonials are individual results and personal experiences. No advice. Results will vary.')); ?>

            </p>
        </div>
    </div>
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\scripts\partials\testimonials-section.blade.php ENDPATH**/ ?>