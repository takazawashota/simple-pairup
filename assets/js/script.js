/**
 * Simple PairUp JavaScript
 */

(function ($) {
    'use strict';

    $(document).ready(function () {

        // Like/Unlike post functionality
        $(document).on('click', '.spu-like-btn', function (e) {
            e.preventDefault();

            var $button = $(this);
            var postId = $button.data('post-id');

            if ($button.hasClass('spu-loading')) {
                return;
            }

            $button.addClass('spu-loading');

            $.ajax({
                url: spuAjax.ajax_url,
                type: 'POST',
                data: {
                    action: 'spu_like_post',
                    nonce: spuAjax.nonce,
                    post_id: postId
                },
                success: function (response) {
                    if (response.success) {
                        if (response.data.action === 'liked') {
                            $button.addClass('liked');
                        } else {
                            $button.removeClass('liked');
                        }

                        $button.find('.spu-like-count').text(response.data.likes_count);

                        // Show notification (optional)
                        showNotification(response.data.message, 'success');
                    } else {
                        showNotification(response.data.message, 'error');
                    }
                },
                error: function () {
                    showNotification('エラーが発生しました。', 'error');
                },
                complete: function () {
                    $button.removeClass('spu-loading');
                }
            });
        });

        // Follow/Unfollow user functionality
        $(document).on('click', '.spu-follow-btn', function (e) {
            e.preventDefault();

            var $button = $(this);
            var userId = $button.data('user-id');

            if ($button.hasClass('spu-loading')) {
                return;
            }

            $button.addClass('spu-loading');

            $.ajax({
                url: spuAjax.ajax_url,
                type: 'POST',
                data: {
                    action: 'spu_follow_user',
                    nonce: spuAjax.nonce,
                    user_id: userId
                },
                success: function (response) {
                    if (response.success) {
                        if (response.data.action === 'followed') {
                            $button.addClass('following');
                            $button.find('.spu-follow-text').text('フォロー中');
                        } else {
                            $button.removeClass('following');
                            $button.find('.spu-follow-text').text('フォローする');
                        }

                        // Show notification (optional)
                        showNotification(response.data.message, 'success');
                    } else {
                        showNotification(response.data.message, 'error');
                    }
                },
                error: function () {
                    showNotification('エラーが発生しました。', 'error');
                },
                complete: function () {
                    $button.removeClass('spu-loading');
                }
            });
        });

        // Form validation for registration
        $('.spu-register-form form').on('submit', function (e) {
            var password = $('#spu_password').val();
            var passwordConfirm = $('#spu_password_confirm').val();

            if (password !== passwordConfirm) {
                e.preventDefault();
                showNotification('パスワードが一致しません。', 'error');
                return false;
            }

            if (password.length < 6) {
                e.preventDefault();
                showNotification('パスワードは6文字以上で入力してください。', 'error');
                return false;
            }
        });

        // Auto-hide notifications after 3 seconds
        setTimeout(function () {
            $('.spu-notification').fadeOut();
        }, 3000);

        // Create post functionality
        $('#spu-create-post-form').on('submit', function (e) {
            e.preventDefault();

            var $form = $(this);
            var $submitBtn = $form.find('.spu-submit-post');
            var $messageDiv = $form.find('.spu-form-message');

            var title = $('#post_title').val().trim();
            var content = '';

            // Get content from TinyMCE or textarea
            if (typeof tinyMCE !== 'undefined' && tinyMCE.get('post_content')) {
                content = tinyMCE.get('post_content').getContent();
            } else {
                content = $('#post_content').val();
            }

            // Validation
            if (!title || !content) {
                $messageDiv.html('<div class="spu-error">タイトルと本文を入力してください。</div>');
                return false;
            }

            // Disable submit button
            $submitBtn.prop('disabled', true).text(spuAjax.messages.post_creating);
            $messageDiv.html('');

            $.ajax({
                url: spuAjax.ajax_url,
                type: 'POST',
                data: {
                    action: 'spu_create_post',
                    nonce: spuAjax.nonce,
                    title: title,
                    content: content
                },
                success: function (response) {
                    if (response.success) {
                        $messageDiv.html('<div class="spu-success">' + response.data.message + '</div>');

                        // Reset form
                        $('#post_title').val('');
                        if (typeof tinyMCE !== 'undefined' && tinyMCE.get('post_content')) {
                            tinyMCE.get('post_content').setContent('');
                        } else {
                            $('#post_content').val('');
                        }

                        // Show notification
                        showNotification(response.data.message, 'success');

                        // Redirect to the new post after 2 seconds
                        setTimeout(function () {
                            window.location.href = response.data.post_url;
                        }, 2000);
                    } else {
                        $messageDiv.html('<div class="spu-error">' + response.data.message + '</div>');
                    }
                },
                error: function () {
                    $messageDiv.html('<div class="spu-error">' + spuAjax.messages.post_error + '</div>');
                },
                complete: function () {
                    $submitBtn.prop('disabled', false).text('投稿する');
                }
            });
        });

    });

    /**
     * Show notification message
     */
    function showNotification(message, type) {
        // Remove existing notification
        $('.spu-notification').remove();

        var notificationClass = type === 'error' ? 'spu-error' : 'spu-success';
        var $notification = $('<div class="spu-notification ' + notificationClass + '">' + message + '</div>');

        $('body').append($notification);

        // Position notification
        $notification.css({
            'position': 'fixed',
            'top': '20px',
            'right': '20px',
            'z-index': '9999',
            'max-width': '300px',
            'animation': 'slideInRight 0.3s ease-out'
        });

        // Auto-hide after 3 seconds
        setTimeout(function () {
            $notification.fadeOut(300, function () {
                $(this).remove();
            });
        }, 3000);
    }

    /**
     * Handle responsive menu toggle (if needed)
     */
    $(document).on('click', '.spu-mobile-menu-toggle', function (e) {
        e.preventDefault();
        $('.spu-mypage-tabs').toggleClass('mobile-open');
    });

    /**
     * Smooth scroll for anchor links
     */
    $(document).on('click', 'a[href^="#"]', function (e) {
        var target = $(this.hash);
        if (target.length) {
            e.preventDefault();
            $('html, body').animate({
                scrollTop: target.offset().top - 100
            }, 300);
        }
    });

    /**
     * Lazy load images (optional enhancement)
     */
    if ('IntersectionObserver' in window) {
        var imageObserver = new IntersectionObserver(function (entries, observer) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    var image = entry.target;
                    image.src = image.dataset.src;
                    image.classList.remove('lazy');
                    imageObserver.unobserve(image);
                }
            });
        });

        document.querySelectorAll('img.lazy').forEach(function (img) {
            imageObserver.observe(img);
        });
    }

    /**
     * Confirm before unfollowing
     */
    $(document).on('mouseenter', '.spu-follow-btn.following', function () {
        var $button = $(this);
        $button.data('original-text', $button.find('.spu-follow-text').text());
        $button.find('.spu-follow-text').text('フォロー解除');
    });

    $(document).on('mouseleave', '.spu-follow-btn.following', function () {
        var $button = $(this);
        var originalText = $button.data('original-text');
        if (originalText) {
            $button.find('.spu-follow-text').text(originalText);
        }
    });

    /**
     * Character counter for bio textarea
     */
    $('#spu_bio').on('input', function () {
        var maxLength = 500;
        var currentLength = $(this).val().length;
        var remaining = maxLength - currentLength;

        if (!$('.spu-bio-counter').length) {
            $(this).after('<div class="spu-bio-counter"></div>');
        }

        $('.spu-bio-counter').text(remaining + ' 文字残り');

        if (remaining < 0) {
            $('.spu-bio-counter').css('color', '#ff1744');
        } else {
            $('.spu-bio-counter').css('color', '#657786');
        }
    });

    /**
     * Infinite scroll for timeline (optional enhancement)
     */
    var loadingMore = false;
    var currentPage = 1;

    $(window).on('scroll', function () {
        if ($('.spu-timeline').length === 0) {
            return;
        }

        var scrollTop = $(window).scrollTop();
        var windowHeight = $(window).height();
        var documentHeight = $(document).height();

        if (scrollTop + windowHeight >= documentHeight - 300 && !loadingMore) {
            loadMorePosts();
        }
    });

    function loadMorePosts() {
        if (!$('.spu-pagination .next').length) {
            return; // No more pages
        }

        loadingMore = true;
        currentPage++;

        var nextPageUrl = $('.spu-pagination .next').attr('href');

        // Show loading indicator
        if (!$('.spu-loading-indicator').length) {
            $('.spu-posts-list').after('<div class="spu-loading-indicator">読み込み中...</div>');
        }

        $.ajax({
            url: nextPageUrl,
            type: 'GET',
            success: function (response) {
                var $response = $(response);
                var $newPosts = $response.find('.spu-post-item');

                if ($newPosts.length) {
                    $('.spu-posts-list').append($newPosts);
                }

                // Update pagination
                var $newPagination = $response.find('.spu-pagination');
                $('.spu-pagination').html($newPagination.html());

                loadingMore = false;
                $('.spu-loading-indicator').remove();
            },
            error: function () {
                loadingMore = false;
                $('.spu-loading-indicator').remove();
                showNotification('投稿の読み込みに失敗しました。', 'error');
            }
        });
    }

})(jQuery);

// Add CSS for slideInRight animation
var style = document.createElement('style');
style.textContent = `
    @keyframes slideInRight {
        from {
            transform: translateX(100%);
            opacity: 0;
        }
        to {
            transform: translateX(0);
            opacity: 1;
        }
    }
    
    .spu-loading-indicator {
        text-align: center;
        padding: 20px;
        color: #657786;
        font-size: 14px;
    }
    
    .spu-bio-counter {
        text-align: right;
        font-size: 12px;
        color: #657786;
        margin-top: 5px;
    }
`;
document.head.appendChild(style);
