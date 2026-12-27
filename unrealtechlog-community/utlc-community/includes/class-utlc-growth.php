<?php
/**
 * Growth: search visibility, sharing and return-visit loops.
 *
 * Search:  JSON-LD (DiscussionForumPosting, QAPage, JobPosting, BreadcrumbList, ProfilePage),
 *          Open Graph/Twitter tags + canonical on community pages, search-engine verification metas,
 *          per-board RSS discovery links, and the community posts in WordPress' sitemap.
 * Sharing: share bar on every post (KakaoTalk, X, Facebook, Naver Band, copy link, native share).
 * Loops:   invite links with a karma reward, email when someone replies, weekly digest email,
 *          "unanswered questions" / "popular this week" / related-post widgets, first-post nudge.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class UTLC_Growth {

	const REF_COOKIE   = 'utlc_ref';
	const DIGEST_HOOK  = 'utlc_weekly_digest';
	const INVITE_KARMA = 10;

	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'head' ), 2 );
		add_filter( 'wpseo_canonical', array( __CLASS__, 'seo_canonical' ), 99 );
		add_filter( 'rank_math/frontend/canonical', array( __CLASS__, 'seo_canonical' ), 99 );
		add_filter( 'wp_sitemaps_post_types', array( __CLASS__, 'sitemap_post_types' ) );

		add_action( 'utlc_single_after_actions', array( __CLASS__, 'share_bar' ) );
		add_action( 'utlc_single_after', array( __CLASS__, 'related_posts' ) );
		add_action( 'utlc_sidebar_home_after', array( __CLASS__, 'sidebar_widgets' ) );
		add_action( 'utlc_sidebar_single_after', array( __CLASS__, 'sidebar_single_widgets' ), 10, 2 );
		add_action( 'utlc_home_before_feed', array( __CLASS__, 'onboarding' ) );

		add_action( 'init', array( __CLASS__, 'capture_ref' ), 1 );
		add_action( 'user_register', array( __CLASS__, 'remember_referrer' ) );
		add_action( 'utlc_after_save_post', array( __CLASS__, 'reward_referrer' ), 20, 3 );
		add_action( 'utlc_profile_self_extra', array( __CLASS__, 'profile_extra' ) );

		add_action( 'wp_insert_comment', array( __CLASS__, 'notify_reply' ), 20, 2 );

		add_action( self::DIGEST_HOOK, array( __CLASS__, 'send_digest' ) );
		add_action( 'init', array( __CLASS__, 'schedule_digest' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle_unsubscribe' ), 1 );
		add_action( 'admin_post_utlc_email_prefs', array( __CLASS__, 'handle_email_prefs' ) );

		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 30 );
	}

	/* ================================================================ helpers */

	protected static function view() {
		return class_exists( 'UTLC_Router' ) ? UTLC_Router::view() : array( 'route' => '' );
	}

	protected static function opt( $key, $default = '' ) {
		$v = function_exists( 'utlc_opt' ) ? utlc_opt( $key ) : null;
		return ( null === $v || '' === $v ) ? $default : $v;
	}

	protected static function seo_plugin_active() {
		return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' );
	}

	/** Canonical URL of the current community page (null when it is not ours). */
	public static function current_url() {
		$v = self::view();
		switch ( $v['route'] ) {
			case 'home':
				$base = function_exists( 'utlc_community_url' ) ? utlc_community_url() : home_url( '/' );
				return $v['pg'] > 1 ? add_query_arg( 'pg', (int) $v['pg'], $base ) : $base;
			case 'board':
				$base = utlc_board_url( $v['board'] );
				return $v['pg'] > 1 ? add_query_arg( 'pg', (int) $v['pg'], $base ) : $base;
			case 'single':
				return get_permalink( $v['post'] );
			case 'profile':
				return utlc_user_url( $v['user'] );
			case 'communities':
				return home_url( '/communities/' );
			case 'apply':
				return home_url( '/apply/' );
		}
		return null;
	}

	/** Plain-text description (≤ 160 chars) for the current page. */
	protected static function description() {
		$v    = self::view();
		$name = (string) self::opt( 'community_name', get_bloginfo( 'name' ) );
		switch ( $v['route'] ) {
			case 'single':
				$post = get_post( $v['post'] );
				if ( class_exists( 'UTLC_Levels' ) && ! UTLC_Levels::can_read( $post ) ) {
					return wp_strip_all_tags( $post->post_title ) . ' — ' . $name . ' 회원 공개 글';
				}
				$raw = 'md' === get_post_meta( $post->ID, '_utlc_format', true ) && class_exists( 'UTLC_Content' )
					? html_entity_decode( UTLC_Content::excerpt( $post->post_content, 150 ), ENT_QUOTES, 'UTF-8' )
					: wp_trim_words( wp_strip_all_tags( $post->post_content ), 40, '…' );
				return apply_filters( 'utlc_growth_description', '' !== trim( $raw ) ? $raw : wp_strip_all_tags( $post->post_title ), $post );
			case 'board':
				return $v['board']->description ? $v['board']->description : $v['board']->name . ' — ' . $name;
			case 'profile':
				return $v['user']->display_name . '님의 ' . $name . ' 프로필 · 작성 글과 포트폴리오';
			case 'apply':
				return '언리얼 엔진 시네마틱·게임·AI 영상 실무 프로젝트 참여 신청';
		}
		return (string) self::opt( 'site_description', '언리얼 엔진 개발자와 3D 아티스트가 질문하고, 작품을 공유하고, 3D 모델을 사고파는 커뮤니티' );
	}

	protected static function image() {
		$v = self::view();
		if ( 'single' === $v['route'] && ( ! class_exists( 'UTLC_Levels' ) || UTLC_Levels::can_read( $v['post'] ) ) ) {
			$img = apply_filters( 'utlc_growth_image', get_the_post_thumbnail_url( $v['post'], 'large' ), get_post( $v['post'] ) );
			if ( $img ) {
				return $img;
			}
		}
		if ( in_array( $v['route'], array( 'board', 'single' ), true ) && ! empty( $v['board'] ) && function_exists( 'utlc_board_banner_url' ) ) {
			$img = utlc_board_banner_url( $v['board'] );
			if ( $img ) {
				return $img;
			}
		}
		return function_exists( 'utlc_asset_img' ) ? utlc_asset_img( 'hero' ) : '';
	}

	/* ================================================================ <head> */

	public static function head() {
		$verify = array(
			'naver-site-verification'  => self::opt( 'naver_verification' ),
			'google-site-verification' => self::opt( 'google_verification' ),
		);
		foreach ( $verify as $name => $val ) {
			$val = preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $val );
			if ( '' !== $val ) {
				echo '<meta name="' . esc_attr( $name ) . '" content="' . esc_attr( $val ) . "\">\n";
			}
		}

		$v = self::view();
		if ( '' === $v['route'] || ! empty( $v['noindex'] ) || 'notfound' === $v['route'] ) {
			return;
		}
		$url = self::current_url();
		if ( ! $url ) {
			return;
		}
		$title = '' !== $v['title'] ? $v['title'] : get_bloginfo( 'name' );
		if ( 'single' === $v['route'] ) {
			$title = html_entity_decode( wp_strip_all_tags( get_the_title( $v['post'] ) ), ENT_QUOTES, 'UTF-8' );
		}
		$desc  = self::description();
		$img   = self::image();

		// Open Graph / Twitter (KakaoTalk, Naver, Facebook, X read these). SEO plugins already print
		// them for posts and board archives, so only fill the pages they cannot describe.
		$plugin_covers = self::seo_plugin_active() && in_array( $v['route'], array( 'single', 'board' ), true );
		if ( ! $plugin_covers ) {
			$tags = array(
				'og:type'        => 'single' === $v['route'] ? 'article' : ( 'profile' === $v['route'] ? 'profile' : 'website' ),
				'og:site_name'   => get_bloginfo( 'name' ),
				'og:locale'      => 'ko_KR',
				'og:title'       => $title,
				'og:description' => $desc,
				'og:url'         => $url,
			);
			foreach ( $tags as $k => $val ) {
				echo '<meta property="' . esc_attr( $k ) . '" content="' . esc_attr( $val ) . "\">\n";
			}
			if ( $img ) {
				echo '<meta property="og:image" content="' . esc_url( $img ) . "\">\n";
			}
			echo '<meta name="twitter:card" content="' . ( $img ? 'summary_large_image' : 'summary' ) . "\">\n";
			echo '<meta name="description" content="' . esc_attr( $desc ) . "\">\n";
			if ( ! self::seo_plugin_active() && 'single' !== $v['route'] ) {
				echo '<link rel="canonical" href="' . esc_url( $url ) . "\">\n";
			}
		}

		// RSS discovery: per board (Naver/Feedly subscribe to these) and all community posts.
		if ( 'board' === $v['route'] ) {
			echo '<link rel="alternate" type="application/rss+xml" title="' . esc_attr( 'r/' . $v['board']->slug . ' RSS' ) . '" href="' . esc_url( get_term_feed_link( $v['board']->term_id, 'utlc_board' ) ) . "\">\n";
		}
		echo '<link rel="alternate" type="application/rss+xml" title="' . esc_attr( get_bloginfo( 'name' ) . ' 커뮤니티 RSS' ) . '" href="' . esc_url( get_post_type_archive_feed_link( 'utlc_post' ) ? get_post_type_archive_feed_link( 'utlc_post' ) : add_query_arg( 'post_type', 'utlc_post', get_feed_link() ) ) . "\">\n";

		$graph = self::structured_data( $v );
		if ( $graph ) {
			echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@graph' => $graph ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "</script>\n";
		}
	}

	public static function seo_canonical( $canonical ) {
		$v = self::view();
		if ( in_array( $v['route'], array( 'home', 'profile', 'communities', 'apply' ), true ) ) {
			$u = self::current_url();
			return $u ? $u : $canonical;
		}
		return $canonical;
	}

	public static function sitemap_post_types( $types ) {
		$pt = get_post_type_object( 'utlc_post' );
		if ( $pt && ! isset( $types['utlc_post'] ) ) {
			$types['utlc_post'] = $pt;
		}
		return $types;
	}

	/* ================================================================ JSON-LD */

	protected static function person( $user_id ) {
		$u = get_userdata( (int) $user_id );
		if ( ! $u ) {
			return array( '@type' => 'Person', 'name' => '탈퇴한 회원' );
		}
		return array(
			'@type' => 'Person',
			'name'  => $u->display_name,
			'url'   => utlc_user_url( $u ),
		);
	}

	protected static function plain( $post ) {
		if ( 'md' === get_post_meta( $post->ID, '_utlc_format', true ) ) {
			return trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $post->post_content ) ) );
		}
		return trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( strip_shortcodes( $post->post_content ) ) ) );
	}

	protected static function counter( $type, $count ) {
		return array(
			'@type'                => 'InteractionCounter',
			'interactionType'      => 'https://schema.org/' . $type,
			'userInteractionCount' => (int) $count,
		);
	}

	/** Approved top-level comments, oldest first (for schema). */
	protected static function comments_for( $post_id, $limit = 20 ) {
		return get_comments(
			array(
				'post_id' => $post_id,
				'status'  => 'approve',
				'parent'  => 0,
				'orderby' => 'comment_date_gmt',
				'order'   => 'ASC',
				'number'  => $limit,
			)
		);
	}

	protected static function comment_text( $c ) {
		return trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $c->comment_content ) ) );
	}

	public static function structured_data( $v ) {
		$graph = array();
		$home  = function_exists( 'utlc_community_url' ) ? utlc_community_url() : home_url( '/' );
		$crumb = array( array( 'name' => (string) self::opt( 'community_name', '커뮤니티' ), 'item' => $home ) );

		if ( 'board' === $v['route'] || 'single' === $v['route'] ) {
			if ( ! empty( $v['board'] ) ) {
				$crumb[] = array( 'name' => $v['board']->name, 'item' => utlc_board_url( $v['board'] ) );
			}
		}

		if ( 'single' === $v['route'] ) {
			$post = get_post( $v['post'] );
			$url  = get_permalink( $post );
			$crumb[] = array( 'name' => wp_strip_all_tags( $post->post_title ), 'item' => $url );
			$locked  = class_exists( 'UTLC_Levels' ) && ! UTLC_Levels::can_read( $post );
			$type    = ( ! empty( $v['board'] ) && class_exists( 'UTLC_Core' ) ) ? UTLC_Core::board_meta( $v['board'], 'utlc_type' ) : 'general';
			$slug    = ! empty( $v['board'] ) ? $v['board']->slug : '';
			$title   = html_entity_decode( wp_strip_all_tags( $post->post_title ), ENT_QUOTES, 'UTF-8' );
			$text    = $locked ? '' : self::plain( $post );
			$score   = (int) get_post_meta( $post->ID, '_utlc_score', true );

			if ( 'recruit' === $type && 'jobs' === $slug && ! $locked && class_exists( 'UTLC_Recruit' ) ) {
				$job = self::job_posting( $post, $text );
				if ( $job ) {
					$graph[] = $job;
				}
			} elseif ( 'qna' === $slug && ! $locked ) {
				$graph[] = self::qa_page( $post, $url, $title, $text, $score );
			} elseif ( ! $locked && '' !== $text ) {
				$item = array(
					'@type'                => 'DiscussionForumPosting',
					'@id'                  => $url . '#post',
					'mainEntityOfPage'     => $url,
					'url'                  => $url,
					'headline'             => $title,
					'isPartOf'             => ! empty( $v['board'] ) ? utlc_board_url( $v['board'] ) : $home,
					'text'                 => $text,
					'author'               => self::person( $post->post_author ),
					'datePublished'        => mysql2date( 'c', $post->post_date_gmt . ' +0000', false ),
					'interactionStatistic' => array(
						self::counter( 'LikeAction', max( 0, $score ) ),
						self::counter( 'CommentAction', (int) $post->comment_count ),
					),
				);
				$edited = (string) get_post_meta( $post->ID, '_utlc_edited', true );
				if ( '' !== $edited ) {
					$item['dateModified'] = mysql2date( 'c', $edited . ' +0000', false );
				}
				$img = apply_filters( 'utlc_growth_image', get_the_post_thumbnail_url( $post, 'large' ), $post );
				if ( $img ) {
					$item['image'] = $img;
				}
				$link = (string) get_post_meta( $post->ID, '_utlc_url', true );
				if ( '' !== $link ) {
					$item['sharedContent'] = array( '@type' => 'WebPage', 'url' => $link );
				}
				$comments = array();
				foreach ( self::comments_for( $post->ID ) as $c ) {
					$t = self::comment_text( $c );
					if ( '' === $t || '1' === (string) get_comment_meta( $c->comment_ID, '_utlc_deleted', true ) ) {
						continue;
					}
					$comments[] = array(
						'@type'         => 'Comment',
						'text'          => $t,
						'author'        => self::person( $c->user_id ),
						'datePublished' => mysql2date( 'c', $c->comment_date_gmt . ' +0000', false ),
						'url'           => $url . '#comment-' . $c->comment_ID,
					);
				}
				if ( $comments ) {
					$item['comment'] = $comments;
				}
				$graph[] = $item;
			}
		} elseif ( 'profile' === $v['route'] ) {
			$u       = $v['user'];
			$graph[] = array(
				'@type'       => 'ProfilePage',
				'dateCreated' => mysql2date( 'c', $u->user_registered . ' +0000', false ),
				'mainEntity'  => array(
					'@type'                => 'Person',
					'name'                 => $u->display_name,
					'alternateName'        => 'u/' . $u->user_nicename,
					'identifier'           => (string) $u->ID,
					'url'                  => utlc_user_url( $u ),
					'interactionStatistic' => array(
						self::counter( 'WriteAction', class_exists( 'UTLC_Levels' ) ? UTLC_Levels::post_count( $u->ID ) : 0 ),
					),
				),
			);
			$crumb[] = array( 'name' => 'u/' . $u->user_nicename, 'item' => utlc_user_url( $u ) );
		} elseif ( 'home' === $v['route'] ) {
			$graph[] = array(
				'@type'           => 'WebSite',
				'name'            => get_bloginfo( 'name' ),
				'url'             => home_url( '/' ),
				'potentialAction' => array(
					'@type'       => 'SearchAction',
					'target'      => array( '@type' => 'EntryPoint', 'urlTemplate' => add_query_arg( 'q', '{search_term_string}', $home ) ),
					'query-input' => 'required name=search_term_string',
				),
			);
		}

		if ( count( $crumb ) > 1 ) {
			$items = array();
			foreach ( $crumb as $i => $c ) {
				$items[] = array( '@type' => 'ListItem', 'position' => $i + 1, 'name' => $c['name'], 'item' => $c['item'] );
			}
			$graph[] = array( '@type' => 'BreadcrumbList', 'itemListElement' => $items );
		}
		return $graph;
	}

	/** QAPage: the question plus answers (top-level comments), highest score first. */
	protected static function qa_page( $post, $url, $title, $text, $score ) {
		$answers = array();
		foreach ( self::comments_for( $post->ID, 30 ) as $c ) {
			$t = self::comment_text( $c );
			if ( '' === $t || '1' === (string) get_comment_meta( $c->comment_ID, '_utlc_deleted', true ) ) {
				continue;
			}
			$answers[] = array(
				'@type'         => 'Answer',
				'text'          => $t,
				'author'        => self::person( $c->user_id ),
				'datePublished' => mysql2date( 'c', $c->comment_date_gmt . ' +0000', false ),
				'url'           => $url . '#comment-' . $c->comment_ID,
				'upvoteCount'   => max( 0, (int) get_comment_meta( $c->comment_ID, '_utlc_score', true ) ),
			);
		}
		usort(
			$answers,
			function ( $a, $b ) {
				return $b['upvoteCount'] - $a['upvoteCount'];
			}
		);
		$q = array(
			'@type'         => 'Question',
			'name'          => $title,
			'text'          => '' !== $text ? $text : $title,
			'answerCount'   => count( $answers ),
			'upvoteCount'   => max( 0, $score ),
			'datePublished' => mysql2date( 'c', $post->post_date_gmt . ' +0000', false ),
			'author'        => self::person( $post->post_author ),
		);
		if ( $answers ) {
			$solved = '해결됨' === get_post_meta( $post->ID, '_utlc_flair', true );
			if ( $solved ) {
				$q['acceptedAnswer'] = array_shift( $answers );
			}
			if ( $answers ) {
				$q['suggestedAnswer'] = $answers;
			}
		}
		return array( '@type' => 'QAPage', 'mainEntity' => $q );
	}

	/** JobPosting for Google for Jobs (needs company name; skipped when closed). */
	protected static function job_posting( $post, $text ) {
		$company = UTLC_Recruit::meta( $post->ID, 'company' );
		if ( '' === $company || UTLC_Recruit::is_closed( $post->ID ) ) {
			return null;
		}
		$map = array(
			'정규직'      => 'FULL_TIME',
			'계약직'      => 'CONTRACTOR',
			'프리랜서·외주' => 'CONTRACTOR',
			'인턴'       => 'INTERN',
			'실무 프로젝트' => 'TEMPORARY',
			'스터디·팀원'   => 'OTHER',
		);
		$type = UTLC_Recruit::meta( $post->ID, 'job_type' );
		$loc  = UTLC_Recruit::meta( $post->ID, 'location' );
		$job  = array(
			'@type'              => 'JobPosting',
			'title'              => html_entity_decode( wp_strip_all_tags( $post->post_title ), ENT_QUOTES, 'UTF-8' ),
			'description'        => '' !== $text ? wpautop( esc_html( $text ) ) : esc_html( $post->post_title ),
			'datePosted'         => mysql2date( 'c', $post->post_date_gmt . ' +0000', false ),
			'hiringOrganization' => array( '@type' => 'Organization', 'name' => $company ),
			'directApply'        => '' === UTLC_Recruit::meta( $post->ID, 'source' ),
			'url'                => get_permalink( $post ),
			'identifier'         => array( '@type' => 'PropertyValue', 'name' => get_bloginfo( 'name' ), 'value' => (string) $post->ID ),
		);
		if ( isset( $map[ $type ] ) ) {
			$job['employmentType'] = $map[ $type ];
		}
		$deadline = UTLC_Recruit::meta( $post->ID, 'deadline' );
		if ( '' !== $deadline ) {
			$job['validThrough'] = $deadline . 'T23:59:59+09:00';
		}
		if ( '' !== $loc && false !== mb_strpos( $loc, '원격' ) ) {
			$job['jobLocationType']                = 'TELECOMMUTE';
			$job['applicantLocationRequirements'] = array( '@type' => 'Country', 'name' => 'KR' );
		} else {
			$job['jobLocation'] = array(
				'@type'   => 'Place',
				'address' => array(
					'@type'           => 'PostalAddress',
					'addressLocality' => '' !== $loc ? $loc : '대한민국',
					'addressCountry'  => 'KR',
				),
			);
		}
		return $job;
	}

	/* ================================================================ share bar */

	public static function enqueue() {
		$v = self::view();
		if ( 'single' !== $v['route'] ) {
			return;
		}
		$key = (string) self::opt( 'kakao_js_key' );
		if ( '' !== $key ) {
			wp_enqueue_script( 'kakao-sdk', 'https://t1.kakaocdn.net/kakao_js_sdk/2.7.4/kakao.min.js', array(), null, true );
		}
		$js = <<<'JS'
(function(){
  var bar=document.querySelector('[data-utlc-sharebar]'); if(!bar){return;}
  var url=bar.getAttribute('data-url'), title=bar.getAttribute('data-title'), key=bar.getAttribute('data-kakao');
  function open(u){ window.open(u,'_blank','noopener,width=620,height=640'); }
  bar.addEventListener('click',function(e){
    var b=e.target.closest('[data-share]'); if(!b){return;} e.preventDefault();
    var t=b.getAttribute('data-share'), eu=encodeURIComponent(url), et=encodeURIComponent(title);
    if(t==='native' && navigator.share){ navigator.share({title:title,url:url}).catch(function(){}); return; }
    if(t==='kakao' && key && window.Kakao){
      try{ if(!Kakao.isInitialized()){ Kakao.init(key); }
        Kakao.Share.sendScrap({requestUrl:url}); return; }catch(err){}
    }
    if(t==='kakao' && navigator.share){ navigator.share({title:title,url:url}).catch(function(){}); return; }
    if(t==='x'){ open('https://twitter.com/intent/tweet?url='+eu+'&text='+et); return; }
    if(t==='facebook'){ open('https://www.facebook.com/sharer/sharer.php?u='+eu); return; }
    if(t==='band'){ open('https://band.us/plugin/share?body='+et+'%0A'+eu+'&route='+encodeURIComponent(location.host)); return; }
    if(navigator.clipboard){ navigator.clipboard.writeText(url).then(function(){ b.textContent='✅ 복사됨'; }); }
    else { window.prompt('링크를 복사하세요', url); }
  });
  if(navigator.share){ var n=bar.querySelector('[data-share="native"]'); if(n){ n.hidden=false; } }
})();
JS;
		wp_register_script( 'utlc-share', false, array(), defined( 'UTLC_VERSION' ) ? UTLC_VERSION : '1', true );
		wp_enqueue_script( 'utlc-share' );
		wp_add_inline_script( 'utlc-share', $js );
	}

	/** Share URL carries the sharer's invite code so new sign-ups credit them. */
	public static function share_url( $post ) {
		$url = get_permalink( $post );
		$uid = get_current_user_id();
		if ( $uid ) {
			$u   = get_userdata( $uid );
			$url = add_query_arg( 'ref', rawurlencode( $u->user_nicename ), $url );
		}
		return $url;
	}

	public static function share_bar( $post ) {
		$post = get_post( $post );
		if ( ! $post || 'publish' !== $post->post_status ) {
			return;
		}
		$url = self::share_url( $post );
		?>
		<div class="utlc-sharebar" data-utlc-sharebar data-url="<?php echo esc_url( $url ); ?>" data-title="<?php echo esc_attr( html_entity_decode( $post->post_title, ENT_QUOTES, 'UTF-8' ) ); ?>" data-kakao="<?php echo esc_attr( (string) self::opt( 'kakao_js_key' ) ); ?>">
			<span class="utlc-sharebar__label">공유하기</span>
			<button type="button" class="utlc-share utlc-share--kakao" data-share="kakao">💬 카카오톡</button>
			<button type="button" class="utlc-share" data-share="band">밴드</button>
			<button type="button" class="utlc-share" data-share="x">X</button>
			<button type="button" class="utlc-share" data-share="facebook">페이스북</button>
			<button type="button" class="utlc-share" data-share="copy">🔗 링크 복사</button>
			<button type="button" class="utlc-share" data-share="native" hidden>📤 더보기</button>
			<?php if ( is_user_logged_in() ) : ?>
				<span class="utlc-muted utlc-sharebar__hint"><?php echo esc_html( sprintf( '내 초대 링크로 공유돼요. 이 링크로 가입한 친구가 첫 글을 쓰면 카르마 +%d', self::INVITE_KARMA ) ); ?></span>
			<?php endif; ?>
		</div>
		<?php
	}

	/* ================================================================ invites */

	public static function capture_ref() {
		if ( is_admin() || empty( $_GET['ref'] ) || is_user_logged_in() ) { // phpcs:ignore
			return;
		}
		$ref = sanitize_title( wp_unslash( $_GET['ref'] ) ); // phpcs:ignore
		if ( '' === $ref || ! get_user_by( 'slug', $ref ) || headers_sent() ) {
			return;
		}
		setcookie( self::REF_COOKIE, $ref, time() + 30 * DAY_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
		$_COOKIE[ self::REF_COOKIE ] = $ref;
	}

	/** Sign-up: remember who invited this member (reward waits for their first post). */
	public static function remember_referrer( $user_id ) {
		if ( empty( $_COOKIE[ self::REF_COOKIE ] ) ) {
			return;
		}
		$ref  = sanitize_title( wp_unslash( $_COOKIE[ self::REF_COOKIE ] ) );
		$from = get_user_by( 'slug', $ref );
		if ( $from && (int) $from->ID !== (int) $user_id ) {
			update_user_meta( $user_id, '_utlc_referred_by', (int) $from->ID );
		}
		if ( ! headers_sent() ) {
			setcookie( self::REF_COOKIE, '', time() - 3600, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
		}
	}

	/**
	 * First published post of an invited member: inviter +10 karma, new member +5.
	 * Paying on the first real post (not on sign-up) keeps fake-account farming worthless.
	 */
	public static function reward_referrer( $post_id, $board = null, $is_edit = false ) {
		$post = get_post( $post_id );
		if ( $is_edit || ! $post || 'publish' !== $post->post_status ) {
			return;
		}
		$uid  = (int) $post->post_author;
		$from = (int) get_user_meta( $uid, '_utlc_referred_by', true );
		if ( ! $from || get_user_meta( $uid, '_utlc_ref_rewarded', true ) || ! get_userdata( $from ) ) {
			return;
		}
		update_user_meta( $uid, '_utlc_ref_rewarded', 1 );
		update_user_meta( $uid, '_utlc_karma', (int) get_user_meta( $uid, '_utlc_karma', true ) + 5 );
		$count = (int) get_user_meta( $from, '_utlc_invites', true );
		if ( $count < 50 ) { // cap rewarded invites per member.
			update_user_meta( $from, '_utlc_invites', $count + 1 );
			update_user_meta( $from, '_utlc_karma', (int) get_user_meta( $from, '_utlc_karma', true ) + self::INVITE_KARMA );
		}
	}

	public static function invite_url( $user_id ) {
		$u = get_userdata( (int) $user_id );
		return $u ? add_query_arg( 'ref', rawurlencode( $u->user_nicename ), home_url( '/join/' ) ) : home_url( '/join/' );
	}

	/* ================================================================ email: replies */

	protected static function wants( $user_id, $key ) {
		return '0' !== (string) get_user_meta( $user_id, '_utlc_mail_' . $key, true );
	}

	public static function unsubscribe_url( $user_id, $key ) {
		$token = wp_hash( 'utlc-unsub|' . $user_id . '|' . $key );
		return add_query_arg( array( 'utlc_unsub' => $key, 'u' => (int) $user_id, 't' => $token ), home_url( '/' ) );
	}

	public static function notify_reply( $comment_id, $comment ) {
		if ( '1' !== (string) $comment->comment_approved || ! $comment->comment_parent ) {
			return;
		}
		$post = get_post( $comment->comment_post_ID );
		if ( ! $post || 'utlc_post' !== $post->post_type ) {
			return;
		}
		$parent = get_comment( $comment->comment_parent );
		if ( ! $parent || ! $parent->user_id || (int) $parent->user_id === (int) $comment->user_id ) {
			return;
		}
		// The post author already gets WordPress' own notice; avoid a second mail.
		if ( (int) $parent->user_id === (int) $post->post_author ) {
			return;
		}
		$to = get_userdata( $parent->user_id );
		if ( ! $to || ! is_email( $to->user_email ) || ! self::wants( $to->ID, 'reply' ) ) {
			return;
		}
		$who  = $comment->comment_author ? $comment->comment_author : '누군가';
		$link = get_permalink( $post ) . '#comment-' . $comment_id;
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$body = $who . "님이 내 댓글에 답글을 달았습니다.\n\n"
			. '"' . wp_trim_words( wp_strip_all_tags( $comment->comment_content ), 40, '…' ) . "\"\n\n"
			. '글: ' . wp_specialchars_decode( $post->post_title, ENT_QUOTES ) . "\n" . $link . "\n\n"
			. "답글 알림 끄기: " . self::unsubscribe_url( $to->ID, 'reply' ) . "\n";
		wp_mail( $to->user_email, '[' . $site . '] ' . $who . '님이 답글을 달았습니다', $body, array( 'List-Unsubscribe: <' . self::unsubscribe_url( $to->ID, 'reply' ) . '>' ) );
	}

	/* ================================================================ email: weekly digest */

	public static function schedule_digest() {
		if ( ! wp_next_scheduled( self::DIGEST_HOOK ) ) {
			// Monday 09:00 KST.
			$tz   = new DateTimeZone( 'Asia/Seoul' );
			$next = new DateTime( 'next monday 09:00', $tz );
			wp_schedule_event( $next->getTimestamp(), 'weekly', self::DIGEST_HOOK );
		}
	}

	/** Top posts of the last 7 days (highest score, then comments). */
	public static function weekly_top( $limit = 5 ) {
		if ( ! class_exists( 'UTLC_Core' ) ) {
			return array();
		}
		$feed = UTLC_Core::feed( array( 'sort' => 'top', 't' => 'week', 'per_page' => $limit ) );
		return $feed['posts'];
	}

	public static function unanswered( $limit = 5 ) {
		$qna = class_exists( 'UTLC_Core' ) ? UTLC_Core::board( 'qna' ) : null;
		if ( ! $qna ) {
			return array();
		}
		return get_posts(
			array(
				'post_type'      => 'utlc_post',
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
				'comment_count'  => 0,
				'tax_query'      => array( array( 'taxonomy' => 'utlc_board', 'field' => 'term_id', 'terms' => (int) $qna->term_id ) ), // phpcs:ignore
				'date_query'     => array( array( 'after' => '30 days ago' ) ),
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
	}

	public static function digest_body( $user_id ) {
		$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$lines = array( $site . " 이번 주 인기 글\n" );
		foreach ( self::weekly_top( 7 ) as $i => $p ) {
			$lines[] = ( $i + 1 ) . '. ' . wp_specialchars_decode( $p->post_title, ENT_QUOTES ) . "\n   " . get_permalink( $p );
		}
		$q = self::unanswered( 5 );
		if ( $q ) {
			$lines[] = "\n답변을 기다리는 질문";
			foreach ( $q as $p ) {
				$lines[] = '- ' . wp_specialchars_decode( $p->post_title, ENT_QUOTES ) . "\n  " . get_permalink( $p );
			}
		}
		$lines[] = "\n친구 초대 링크 (친구가 가입 후 첫 글을 쓰면 카르마 +" . self::INVITE_KARMA . '): ' . self::invite_url( $user_id );
		$lines[] = '주간 소식 메일 끄기: ' . self::unsubscribe_url( $user_id, 'digest' );
		return implode( "\n", $lines );
	}

	public static function send_digest() {
		if ( ! self::weekly_top( 1 ) ) {
			return; // nothing new this week.
		}
		$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$users = get_users( array( 'fields' => array( 'ID', 'user_email' ), 'number' => 2000 ) );
		foreach ( $users as $u ) {
			if ( ! is_email( $u->user_email ) || ! self::wants( $u->ID, 'digest' ) || ( function_exists( 'utlc_is_banned' ) && utlc_is_banned( $u->ID ) ) ) {
				continue;
			}
			wp_mail( $u->user_email, '[' . $site . '] 이번 주 인기 글과 답변을 기다리는 질문', self::digest_body( $u->ID ), array( 'List-Unsubscribe: <' . self::unsubscribe_url( $u->ID, 'digest' ) . '>' ) );
		}
	}

	public static function handle_unsubscribe() {
		if ( empty( $_GET['utlc_unsub'] ) ) { // phpcs:ignore
			return;
		}
		$key = sanitize_key( wp_unslash( $_GET['utlc_unsub'] ) ); // phpcs:ignore
		$uid = isset( $_GET['u'] ) ? absint( $_GET['u'] ) : 0; // phpcs:ignore
		$t   = isset( $_GET['t'] ) ? sanitize_text_field( wp_unslash( $_GET['t'] ) ) : ''; // phpcs:ignore
		if ( ! in_array( $key, array( 'reply', 'digest' ), true ) || ! $uid || ! hash_equals( wp_hash( 'utlc-unsub|' . $uid . '|' . $key ), $t ) ) {
			wp_die( esc_html( '잘못된 수신 거부 링크입니다.' ), '', array( 'response' => 400 ) );
		}
		update_user_meta( $uid, '_utlc_mail_' . $key, '0' );
		wp_die( esc_html( 'reply' === $key ? '답글 알림 메일을 껐습니다. 프로필에서 다시 켤 수 있어요.' : '주간 소식 메일을 껐습니다. 프로필에서 다시 켤 수 있어요.' ), esc_html( '수신 거부 완료' ), array( 'response' => 200 ) );
	}

	public static function handle_email_prefs() {
		check_admin_referer( 'utlc_email_prefs' );
		$uid = get_current_user_id();
		if ( ! $uid ) {
			wp_die( esc_html( '로그인이 필요합니다.' ) );
		}
		foreach ( array( 'reply', 'digest' ) as $k ) {
			update_user_meta( $uid, '_utlc_mail_' . $k, empty( $_POST[ $k ] ) ? '0' : '1' );
		}
		if ( function_exists( 'utlc_flash' ) ) {
			utlc_flash( '메일 설정을 저장했습니다.', 'success' );
		}
		wp_safe_redirect( utlc_user_url( $uid ) );
		exit;
	}

	/* ================================================================ widgets */

	protected static function mini_list( $title, $posts, $empty = '' ) {
		if ( ! $posts && '' === $empty ) {
			return;
		}
		echo '<div class="utlc-card utlc-side-card"><div class="utlc-side-card__head">' . esc_html( $title ) . '</div><ul class="utlc-mini-list">';
		if ( ! $posts ) {
			echo '<li class="utlc-muted">' . esc_html( $empty ) . '</li>';
		}
		foreach ( $posts as $p ) {
			echo '<li><a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( html_entity_decode( $p->post_title, ENT_QUOTES, 'UTF-8' ) ) . '</a><span class="utlc-muted"> · 💬 ' . (int) $p->comment_count . '</span></li>';
		}
		echo '</ul></div>';
	}

	public static function sidebar_widgets() {
		self::mini_list( '🔥 이번 주 인기 글', self::weekly_top( 5 ) );
		self::mini_list( '🙋 답변을 기다리는 질문', self::unanswered( 5 ), '지금은 모든 질문에 답이 달렸어요.' );
		self::invite_card();
	}

	public static function sidebar_single_widgets( $post, $board ) {
		self::mini_list( '🙋 답변을 기다리는 질문', self::unanswered( 5 ) );
		self::invite_card();
	}

	protected static function invite_card() {
		$uid = get_current_user_id();
		echo '<div class="utlc-card utlc-side-card"><div class="utlc-side-card__head">🤝 친구 초대</div><div class="utlc-side-card__body">';
		if ( $uid ) {
			$url = self::invite_url( $uid );
			echo '<p>' . esc_html( sprintf( '초대 링크로 가입한 친구가 첫 글을 올리면 나는 카르마 +%d, 친구는 +5를 받아요.', self::INVITE_KARMA ) ) . '</p>';
			echo '<div class="utlc-invite"><input class="utlc-input" type="text" readonly value="' . esc_attr( $url ) . '" onclick="this.select()"><button type="button" class="utlc-btn utlc-btn--sm" onclick="var i=this.previousElementSibling;i.select();if(navigator.clipboard){navigator.clipboard.writeText(i.value);}this.textContent=\'복사됨\';">복사</button></div>';
			echo '<p class="utlc-muted">지금까지 초대한 회원: ' . (int) get_user_meta( $uid, '_utlc_invites', true ) . '명</p>';
		} else {
			echo '<p>언리얼·CG·AI 크리에이터들과 질문하고 작업을 공유해 보세요.</p><a class="utlc-btn utlc-btn--primary" href="' . esc_url( utlc_join_url() ) . '">무료로 가입하기</a>';
		}
		echo '</div></div>';
	}

	/** Related posts: same board first, by score, excluding the current one. */
	public static function related_posts( $post ) {
		$post  = get_post( $post );
		$board = class_exists( 'UTLC_Core' ) ? UTLC_Core::post_board( $post ) : null;
		if ( ! $post || ! $board ) {
			return;
		}
		$feed  = UTLC_Core::feed( array( 'board_id' => (int) $board->term_id, 'sort' => 'top', 't' => 'month', 'per_page' => 7 ) );
		$items = array();
		foreach ( $feed['posts'] as $p ) {
			if ( (int) $p->ID !== (int) $post->ID ) {
				$items[] = $p;
			}
		}
		if ( count( $items ) < 3 ) {
			$more = UTLC_Core::feed( array( 'board_id' => (int) $board->term_id, 'sort' => 'new', 'per_page' => 7 ) );
			foreach ( $more['posts'] as $p ) {
				if ( (int) $p->ID !== (int) $post->ID && ! in_array( (int) $p->ID, wp_list_pluck( $items, 'ID' ), false ) ) {
					$items[] = $p;
				}
			}
		}
		$items = array_slice( $items, 0, 5 );
		if ( ! $items ) {
			return;
		}
		echo '<section class="utlc-card utlc-related"><h2 class="utlc-related__title">' . esc_html( 'r/' . $board->slug . '의 다른 글' ) . '</h2><ul class="utlc-mini-list">';
		foreach ( $items as $p ) {
			echo '<li><a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( html_entity_decode( $p->post_title, ENT_QUOTES, 'UTF-8' ) ) . '</a><span class="utlc-muted"> · ▲ ' . (int) get_post_meta( $p->ID, '_utlc_score', true ) . ' · 💬 ' . (int) $p->comment_count . '</span></li>';
		}
		echo '</ul></section>';
	}

	/** Nudge for visitors and members with no posts yet. */
	public static function onboarding( $view ) {
		if ( ! empty( $view['q'] ) || ( isset( $view['pg'] ) && $view['pg'] > 1 ) ) {
			return;
		}
		$uid = get_current_user_id();
		if ( ! $uid ) {
			echo '<div class="utlc-card utlc-onboard"><div><strong>언리얼·CG·AI 크리에이터 커뮤니티에 오신 걸 환영해요 👋</strong><p class="utlc-muted">질문하고, 작업을 공유하고, 채용·실무 프로젝트에 지원해 보세요. 가입은 1분이면 끝나요.</p></div><a class="utlc-btn utlc-btn--primary" href="' . esc_url( utlc_join_url() ) . '">가입하기</a></div>';
			return;
		}
		if ( class_exists( 'UTLC_Levels' ) && 0 === UTLC_Levels::post_count( $uid ) ) {
			$free = class_exists( 'UTLC_Core' ) ? UTLC_Core::board( 'free' ) : null;
			echo '<div class="utlc-card utlc-onboard"><div><strong>첫 글을 남겨 보세요 ✍️</strong><p class="utlc-muted">글 1개와 댓글 3개를 남기면 Lv.2 일반 등급이 되어 해외 사례 분석 같은 회원 공개 글을 볼 수 있어요.</p></div><a class="utlc-btn utlc-btn--primary" href="' . esc_url( utlc_submit_url( $free ) ) . '">자기소개 쓰기</a></div>';
		}
	}

	/** Own profile: invite link + email preferences. */
	public static function profile_extra( $user ) {
		if ( class_exists( 'UTLC_Levels' ) ) {
			echo '<div class="utlc-card utlc-side-card"><div class="utlc-side-card__head">🏅 등급 기준</div><div class="utlc-side-card__body">' . UTLC_Levels::rules_html() . '<p class="utlc-muted">글과 댓글을 남기면 조건을 채우는 순간 자동으로 등급이 올라갑니다.</p></div></div>'; // phpcs:ignore -- escaped inside
		}
		echo '<div class="utlc-card utlc-side-card"><div class="utlc-side-card__head">🤝 친구 초대 · 🔔 알림</div><div class="utlc-side-card__body">';
		$url = self::invite_url( $user->ID );
		echo '<div class="utlc-invite"><input class="utlc-input" type="text" readonly value="' . esc_attr( $url ) . '" onclick="this.select()"></div>';
		echo '<p class="utlc-muted">초대해서 첫 글까지 쓴 회원: ' . (int) get_user_meta( $user->ID, '_utlc_invites', true ) . '명</p>';
		self::email_prefs_form( $user->ID );
		echo '</div></div>';
	}

	/** Email preference form for the profile page (self only). */
	public static function email_prefs_form( $user_id ) {
		?>
		<form class="utlc-email-prefs" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="utlc_email_prefs">
			<?php wp_nonce_field( 'utlc_email_prefs' ); ?>
			<strong>메일 알림</strong>
			<label class="utlc-check"><input type="checkbox" name="reply" value="1" <?php checked( self::wants( $user_id, 'reply' ) ); ?>> 내 댓글에 답글이 달리면</label>
			<label class="utlc-check"><input type="checkbox" name="digest" value="1" <?php checked( self::wants( $user_id, 'digest' ) ); ?>> 주간 인기 글 소식 (월요일 아침)</label>
			<button type="submit" class="utlc-btn utlc-btn--sm">저장</button>
		</form>
		<?php
	}
}
