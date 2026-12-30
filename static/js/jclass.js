/**
 * N, default JS API for NERDZ - TEMPLATE, JS class
 */
function N() /* THE FATHER of God (class/object/function)*/
{
    this.json = function(){}; /*namespace json */
    this.html = function(){}; /*namespace html */
    this.tmp = "";

    this.reloadCaptcha = function()
    {
        var v = $("#captcha");
        if(v.length)
            v.attr("src","/static/images/captcha.php?a"+Math.random()+'b');
    };

    this.yt = function(a, vid)
    {
        a.removeClass ("yt_frame");
        var iframe;
        switch (a.attr ("data-host"))
        {
            case "youtube":
                iframe = '<iframe style="border:0px;width:560px; height:340px; margin: auto" title="YouTube video" style="width:460px; height:340px" src="https://www.youtube.com/embed/'+vid+'?wmode=opaque" allowfullscreen></iframe>';
            break;
            case "vimeo":
                iframe = '<iframe style="margin: auto" src="https://player.vimeo.com/video/'+vid+'?badge=0&amp;color=ffffff" width="500" height="281" frameborder="0" webkitallowfullscreen mozallowfullscreen allowfullscreen></iframe>';
            break;
            case "dailymotion":
                iframe = '<iframe style="margin: auto" frameborder="0" width="480" height="270" src="https://www.dailymotion.com/embed/video/'+vid+'" allowfullscreen></iframe>';
            break;
            case "facebook":
                iframe = '<iframe style="margin: auto" src="https://www.facebook.com/video/embed?video_id='+vid+'" frameborder="0"></iframe>';
            break;
            case "imgur":
                iframe = '<video src="https://i.imgur.com/'+vid+'.webm" controls autoplay></video>';
            break;
            case "nerdz":
                // a video of the media host: its address is the page's (Config MEDIA_URL), the id letters and digits
                var base = String (a.attr ("data-base") || '');
                if (!/^https?:\/\/[a-z0-9.:-]+$/i.test (base) || !/^[0-9a-z]{7}$/i.test (vid))
                    return;
                iframe = '<video src="'+base+'/'+vid+'.webm" poster="'+base+'/'+vid+'.poster.webp" controls autoplay playsinline style="max-width:100%; max-height:80vh"></video>';
            break;
        }
        a.html ('<div style="width:100%; text-align:center"><br />'+iframe+'</div>');
        a.css ('cursor','default');
    };

    this.vimeoThumbnail = function(img) {
        var video_id = $(img).parent().attr ("data-vid");
        $.ajax ({
            type:     "GET",
            url:      "https://vimeo.com/api/v2/video/" + video_id + ".json",
            jsonp:    "callback",
            dataType: "jsonp",
            success:  function (data) {
                img.src = data[0].thumbnail_large;
                img.onload = null;
            }
        });
    };

    this.facebookThumbnail = function(img) {
        var video_id = $(img).parent().attr ("data-vid");
        img.src = "https://graph.facebook.com/"+video_id+"/picture";
        img.onload = null;
    };

    this.loadTweet = function (img) {
        var $img = $(img);
        if (!("processedTweets" in this)) this.processedTweets = [];
        // FIXME: this UUID stuff is used to circumvent a stupid (and unknown)
        // bug in something which calls the .onload() handler more than once.
        // Setting a flag like .attr ("data-processed", true) does not work, and for
        // some reason the object differs in the second onload call. If someone
        // is able to fix this, then please do it.
        // NOTE: using the twitter ID as a UUID is not a viable choice, because
        // multiple [twitter] tags with the same ID will fail.
        if ($.inArray ($img.attr ("data-uuid"), this.processedTweets) !== -1) return;
        this.processedTweets.push ($img.attr ("data-uuid"));
        var id = $img.attr ("data-id"), failHandler = function (msg) {
            img.onload = null;
            $img.attr ({
                src:   "/static/images/twitter_fail.png",
                title: msg
            });
        };
        // Potential bug fixer: you may use the following line to check if you
        // have fixed the issue.
        //console.log ("Processing tweet: " + id);
        // sanitize the tweet id
        if (id.indexOf ("/") !== -1)
            id = id.split ("/").pop();
        if (!/^\d+$/.test (id))
            return failHandler ("Invalid ID");

        if (!window.__twttrlr) {
            document.body.appendChild ($(document.createElement ("script")).attr ({
                type: "application/javascript",
                src:  "https://platform.twitter.com/widgets.js",
                async: true
            })[0]);
            window.__twttrlr = 1;
        }

        $.ajax ({
            type:     "POST",
            url:      "/embed_tweet.php",
            dataType: "json",
            data:     { id: id },
            cache:    true,
            success:  function (json) {
                if (json.errors)
                    return failHandler (json.errors[0].message);
                var $div = $(document.createElement ("div")).html (json.html);
                $div.insertBefore ($img);
                $img.remove();
                if (typeof twttr !== "undefined")
                    twttr.widgets.load();
            }
        });
    };

    this.imgErr = function (obj) {
        $(obj).unbind("error").attr("src", "/static/images/onErrorImg.php");
    };

    this.imgLoad = function(obj) {
        var $obj = $(obj);
        if (/onErrorImg\.php/i.test ($obj.attr ("src")))
        {
            $obj.prev().remove();
            $obj.parent().removeClass()[0].onclick = null;
        }
        else
        {
            var dad = $obj.parent();
            // "boxed" image
            if (dad.hasClass("img_frame")) {
                var post = dad.parent();
                var w = $obj[0].naturalWidth, h = $obj[0].naturalHeight;

                if (w < post.width() && h < 512) {
                    $obj.prev().remove();
                    dad[0].onclick = null;
                    dad.removeClass("img_frame").addClass("img_frame_extended");
                    $obj.css('max-width', '100%');
                } else {
                    // center into the box
                    var m = (117 - $obj.height()) / 2;
                    if (m > 1) {
                        $obj.css ("margin-top", m);
                    }
                }
            }
        }
    };

    /**
     * getStaticData
     * Description: returns the array of static stuff in the header.
     */
    this.getStaticData = function() {
        if (typeof window.N.static !== 'object')
            return {};
        return window.N.static;
    };

    /**
     * getLangData
     * Description: returns getStaticData().lang if available
     */
    this.getLangData = function() {
        if (typeof window.N.static === 'object' && typeof window.N.static.lang === 'object')
            return this.getStaticData().lang;
        return {};
    };

    /**
     * isPostPage
     * Description: returns true on the page of a single post (/user.12, /project:12), which shows
     *              its images and videos in full. The lists show thumbnails.
     */
    this.isPostPage = function() {
        return /[.:]\d+$/.test (window.location.pathname) || /[?&]pid=\d/.test (window.location.search);
    };

    /**
     * isLoggedIn
     * Description: returns true if the user is logged in.
     */
    this.isLoggedIn = function() {
        return $("#pmcounter").length > 0;
    };

    /**
     * getTemplateVars
     * Description: returns the template variables
     */
    this.getTemplateVars = function() {
        return N.tplVars;
    };
}

var N = new N();

N.json = function()
{
    this.pm = function(){};
    this.project = function(){};
    this.profile = function(){};

    this.post = function(path,param,done)
    {
        // a message that still holds the placeholder of an upload (N.media) waits for it: sent
        // now, it would publish the placeholder. The template shows the answer as the server's.
        if (param && typeof param.message === 'string' && N.media && N.media.uploading (param.message)) {
            setTimeout (function() {
                done ({ status: 'error', message: N.media.lang ('MEDIA_WAIT_UPLOADS', 'Wait for the uploads to finish') });
            }, 0);
            return;
        }
        return $.ajax({
            type: 'POST',
            url: path,
            data: param,
            dataType: 'json'
        }).done(function(data) { done(data); });
    };

    /**
    * User login
    * @parameters: { username, password, setcookie, tok[ ,offline][, query_string] }
    * offline: if is set don't mark the user as online for this session
    * query_string: to append an additional query string as get parameters
    */
    this.login = function(jObj,done)
    {
        var qs = /query_string=([^&|]+)/g.exec(jObj);
        // OAuth2 parameter check
        if(qs !== null && qs[1].includes("client_id") && qs[1].includes("response_type")) {
            qs = '?' + decodeURIComponent(qs[1]) + '&redirect=' + encodeURIComponent('/oauth2/authorize.php')
        } else {
            qs = '';
        }
        this.post ('/pages/profile/login.json.php' + qs, jObj, function(d) {
            done(d);
        });
    };

    /**
     * Logout user
     * @parameter: { tok }
     */
    this.logout = function(jObj,done)
    {
        this.post('/pages/profile/logout.json.php',jObj,function(d) {
            done(d);
        });
    };

    /**
     * Reset userpassword
     * @parameters: {captcha, email} or {reset-token, new-password}
     */
    this.resetPassword = function(jObj,done)
    {
        this.post('/pages/reset.json.php',jObj,function(d) {
            done(d);
        });
    };

    /**
     * Register to nerdz
     * @parameters: { name, surname, username, password, captcha, birth_day, birth_year, birth_month, email }
     */
    this.register = function(jObj, done)
    {
        N.json.post('/pages/register.json.php',jObj,function(d) {
            done(d);
        });
    };

    /**
     * Create project
     * @paramters: {name, description, captcha}
     */
    this.createProject = function(jObj,done)
    {
        N.json.post('/pages/project/create.json.php',jObj,function(d) {
            done(d);
        });
    };

    /**
     * Create a new application
     * @paramters: {name, description, redirect_uri, scope (array), captcha}
     */
    this.createApplication = function(jObj,done)
    {
        N.json.post('/pages/application/create.json.php',jObj,function(d) {
            done(d);
        });
    };

    /**
     * Set template variables
     * @parameters: {vars: designer defined object, tok}
     */
    this.setTemplateVars = function(jObj, done)
    {
        N.json.post('/pages/preferences/themes.html.json.php?action=vars',{"vars": jObj.vars, "tok": jObj.tok},function(d) {
            N.tplVars = jObj.vars;
            done(d);
        });
    };

    /**
     * Mark a notification as read (the ones about the same post, together)
     * @parameters: {type, hpid} for posts, comments and mentions; {type, from, to} for the others
     * done gets the response; on success its message is the new unread count
     */
    this.markNotificationRead = function(jObj, done)
    {
        N.json.post('/pages/profile/notifyRead.json.php?action=one', jObj, function(d) {
            if (d.status == 'ok')
                $(document).trigger ('nerdz_internal:set_count', [ 'notification', d.message ]);
            done(d);
        });
    };

    /**
     * Mark every notification as read
     */
    this.markAllNotificationsRead = function(done)
    {
        N.json.post('/pages/profile/notifyRead.json.php?action=all', {}, function(d) {
            if (d.status == 'ok')
                $(document).trigger ('nerdz_internal:set_count', [ 'notification', d.message ]);
            done(d);
        });
    };
};

N.json = new N.json();

N.json.profile = function()
{
    var pp = "/pages/profile/";

    this.post = function(path, jObj,done)
    {
        return N.json.post(pp + path,jObj,done);
    };

    /**
     * New post in profile
     * @Parameters: { message, to }
     */
    this.newPost = function(jObj,done)
    {
        this.post('board.json.php?action=add',jObj,function(d) {
            done(d);
        });
    };

    /**
    * Get post from profile (to put in a textarea, before editing)
    * (in json namespace is not parsed)
    * @Parameters: { hpid }
    */
    this.getPost = function(jObj,done)
    {
        this.post('board.json.php?action=get',jObj,function(d) {
            done(d);
        });
    };

    /**
    * Get comment from profile post (to put in a textarea, before editing)
    * (in json namespace is not parsed)
    * @Parameters: { hcid }
    */
    this.getComment = function(jObj,done)
    {
        this.post('comments.json.php?action=get',jObj,function(d) {
            done(d);
        });
    };

    /** create a nerdz post sharing the content of a url
     * @parameters: {to, comment, url}
     * to: optional, receipt id (default myself)
     * comment: optional, text content to add
     * url: a valid url
     */
    this.share = function(jObj,done)
    {
        this.post('share.json.php',jObj,function(d) {
            done(d);
        });
    };

    /**
    * Delete post from profile
    * *** you MUST call before delPostConfim({hpid: hpid}), to get a "are you sure?" message and make delete of post possible
    * @Parameters: { hpid }
    */
    this.delPost = function(jObj,done)
    {
        this.post('board.json.php?action=del',jObj,function(d) {
            done(d);
        });
    };

    /**
    * Make possible to delete a post, and get a message of confirmation
    * @Parameters: { hpid }
    */
    this.delPostConfirm = function(jObj,done)
    {
        this.post('board.json.php?action=delconfirm',jObj,function(d) {
            done(d);
        });
    };

    /**
     * edit post in profile
     * @Parameters: { hpid, message }
     */
    this.editPost = function(jObj,done)
    {
        this.post('board.json.php?action=edit',jObj,function(d) {
            done(d);
        });
    };

    /**
    * edit profile post commment
    * (in json namespace is not parsed)
    * @Parameters: { hcid, message }
    */
    this.editComment = function(jObj,done)
    {
        this.post('comments.json.php?action=edit',jObj,function(d) {
            done(d);
        });
    };

    /**
    * Add comment on profile post
    * @Parameters: { hpid, message }
    * hpid: hidden post id (post which comment refer to)
    */
    this.addComment = function(jObj,done)
    {
        this.post('comments.json.php?action=add',jObj,function(d) {
            done(d);
        });
    };

    /**
    * Delete comment in profile post
    * @parameters: { hcid }
    * hcid: hidden comment id
    */
    this.delComment = function(jObj,done)
    {
        this.post('comments.json.php?action=del',jObj,function(d) {
            done(d);
        });
    };

    /**
     * Follow the user (id)
     * @parameters: { id }
     */
    this.follow = function(jObj,done)
    {
        this.post('follow.json.php?action=add',jObj,function(d) {
            done(d);
        });
    };

    /**
     * Unfollow the user (id)
     * @parameters: {id}
     */
    this.unfollow = function(jObj,done)
    {
        this.post('follow.json.php?action=del',jObj,function(d) {
            done(d);
        });
    };

    /**
     * Blacklist the user (id)
     * @parameters: { id,motivation }
     * motivation: a valid motivation (not required)
     */
    this.blacklist = function(jObj,done)
    {
        this.post('blacklist.json.php?action=add',jObj,function(d) {
            done(d);
        });
    };

    /**
     * Remove from blacklist the user (id)
     * @parameters: { id }
     */
    this.unblacklist = function(jObj,done)
    {
        this.post('blacklist.json.php?action=del',jObj,function(d) {
            done(d);
        });
    };

    /**
     * Don't receive notifications from comments of a user, in that post
     * @parameters: {from, hpid}
     * from: fromid (users to "silent" notification)
     * hpid: hidden post id (POST, NOT COMMENT)
     */
    this.noNotifyFromUserInPost = function(jObj,done)
    {
        this.post('nonotify.json.php?action=add',jObj,function(d) {
            done(d);
        });
    };

    /**
     * Don't receive notifications from comments of a user, in that post
     * @parameters: {hpid}
     * hpid: hidden post id (POST, NOT COMMENT)
     */
    this.noNotifyForThisPost = function(jObj,done)
    {
        this.post('nonotify.json.php?action=add',jObj,function(d) {
            done(d);
        });
    };

    /**
     * Restart to receive notifications from comments of a user, in that post
     * @parameters: {from, hpid}
     * from: fromid (users to "silent" notification)
     * hpid: hidden post id (POST, NOT COMMENT)
     */
    this.reNotifyFromUserInPost = function(jObj,done)
    {
        this.post('nonotify.json.php?action=del',jObj,function(d) {
            done(d);
        });
    };

    /**
     * Restart to receive notifications in this post
     * @parameters: {hpid}
     * hpid: hidden post id (POST, NOT COMMENT)
     */
    this.reNotifyForThisPost = function(jObj,done)
    {
        this.post('nonotify.json.php?action=del',jObj,function(d) {
            done(d);
        });
    };

    /**
     * Lurk that post
     * @parameters: {hpid}
     * hpid: hidden post id
     */
    this.lurkPost = function(jObj,done)
    {
        this.post('lurke.json.php?action=add',jObj,function(d) {
            done(d);
        });
    };

    /**
     * unlurke that post
     * @parameters: {hpid}
     * hpid: hidden post id
     */
    this.unlurkPost = function(jObj,done)
    {
        this.post('lurke.json.php?action=del',jObj,function(d) {
            done(d);
        });
    };

    /**
     * Bookmark that post
     * @parameters: {hpid}
     * hpid: hidden post id
     */
    this.bookmarkPost = function(jObj,done)
    {
        this.post('bookmark.json.php?action=add',jObj,function(d) {
            done(d);
        });
    };

    /**
     * unbookmark that post
     * @parameters: {hpid}
     * hpid: hidden post id
     */
    this.unbookmarkPost = function(jObj,done)
    {
        this.post('bookmark.json.php?action=del',jObj,function(d) {
            done(d);
        });
    };

    /**
     * close that post
     * @parameters: {hpid}
     * hpid: hidden post id
     */
    this.closePost = function(jObj,done)
    {
        this.post('post.json.php?action=close',jObj,function(d) {
            done(d);
        });
    };

    /**
     * open that post
     * @parameters: {hpid}
     * hpid: hidden post id
     */
    this.openPost = function(jObj,done)
    {
        this.post('post.json.php?action=open',jObj,function(d) {
            done(d);
        });
    };

    /**
     * set thumbs for post
     * @parameters;  {hpid, thumb}
     * hpid: hidden post id
     * vote: vote (-1,0,1)
     */
    this.thumbs = function(jObj, done)
    {
        this.post('thumbs.json.php',jObj, function(d) {
            done(d);
        });
    };

    /**
     * set thumbs for comments
     * @parameters;  {hcid, thumb}
     * hcid: hidden comment id
     * vote: vote (-1,0,1)
     */
    this.cthumbs = function(jObj, done)
    {
        this.post('thumbs.json.php',$.extend(jObj,{comment:true}), function(d) {
            done(d);
        });
    };

    /**
     * get revison for post
     * @parameters; {hpid, revNo}
     * hpid: hidden post id
     * revNo: revision number
     */
    this.getRevision = function(jObj, done)
    {
        this.post('revisions.json.php', $.extend({ truncate: N.isPostPage() ? 0 : 1 }, jObj), function(d) {
            done(d);
        });
    };

    /**
     * get revison for comment
     * @parameters; {hcid, revNo}
     * hcid: hidden comment id
     * revNo: revision number
     */
    this.getCommentRevision = function(jObj, done)
    {
        this.post('revisions.json.php', $.extend(jObj, {comment:true}), function(d) {
            done(d);
        });
    };

};

N.json.profile = new N.json.profile();

N.json.project = function()
{
    var pp = '/pages/project/';
    this.post = function(path, jObj,done)
    {
        return N.json.post(pp + path,jObj,done);
    };

    /**
    * New post in project
    * @Parameters: { message, to [, news, issue] }
    * to: project id
    * news:  optional. If present: 1 if news 0 otherwise
    * issue: optional. If present: 1 to get, in the answer, issue: the address of the form of a new
    *        issue on GitHub filled in with the post (null: none), 0 otherwise
    */
    this.newPost = function(jObj,done)
    {
        this.post('board.json.php?action=add',jObj,function(d) {
            done(d);
        });
    };

    /**
    * Get post from project(to put in a textarea, before editing)
    * not parsed
    * @Parameters: { hpid }
    */
    this.getPost = function(jObj,done)
    {
        this.post('board.json.php?action=get',jObj,function(d) {
            done(d);
        });
    };

    /**
    * Get comment from profile post (to put in a textarea, before editing)
    * (in json namespace is not parsed)
    * @Parameters: { hcid }
    */
    this.getComment = function(jObj,done)
    {
        this.post('comments.json.php?action=get',jObj,function(d) {
            done(d);
        });
    };

    /**
    * edit post in project
    * @Parameters: { hpid, message }
    */
    this.editPost = function(jObj,done)
    {
        this.post('board.json.php?action=edit',jObj,function(d) {
            done(d);
        });
    };

    /**
    * Get comment from profile post (to put in a textarea, before editing)
    * (in json namespace is not parsed)
    * @Parameters: { hcid, message }
    */
    this.editComment = function(jObj,done)
    {
        this.post('comments.json.php?action=edit',jObj,function(d) {
            done(d);
        });
    };

    /**
    * Delete post from project
    * *** you MUST call before delPostConfim({hpid: hpid}), to get a "are you sure?" message and make delete of post possible
    * @Parameters: { hpid }
    */
    this.delPost = function(jObj,done)
    {
        this.post('board.json.php?action=del',jObj,function(d) {
            done(d);
        });
    };

    /**
    * Make possible to delete a post, and get a message of confirmation
    * @Parameters: { hpid }
    */
    this.delPostConfirm = function(jObj,done)
    {
        this.post('board.json.php?action=delconfirm',jObj,function(d) {
            done(d);
        });
    };

    /**
    * Add comment on profile post
    * @Parameters: { hpid, message }
    * hpid: hidden post id (post which comment refer to)
    */
    this.addComment = function(jObj,done)
    {
        this.post('comments.json.php?action=add',jObj,function(d) {
            done(d);
        });
    };

    /**
    * Delete comment in project post
    * @parameters: { hcid }
    * hcid: hidden comment id
    */
    this.delComment = function(jObj,done)
    {
        this.post('comments.json.php?action=del',jObj,function(d) {
            done(d);
        });
    };

    /**
     * Follow the project (id)
     * @parameters: {id }
     */
    this.follow = function(jObj,done)
    {
        this.post('follow.json.php?action=add',jObj,function(d) {
            done(d);
        });
    };

    /**
     * Unfollow the project (id)
     * @parameters: {id}
     */
    this.unfollow = function(jObj,done)
    {
        this.post('follow.json.php?action=del',jObj,function(d) {
            done(d);
        });
    };

    /**
     * Don't receive notifications from comments of a user, in that post
     * @parameters: {from, hpid}
     * from: fromid (users to "silent" notification)
     * hpid: hidden post id (POST, NOT COMMENT)
     */
    this.noNotifyFromUserInPost = function(jObj,done)
    {
        this.post('nonotify.json.php?action=add',jObj,function(d) {
            done(d);
        });
    };

    /**
     * Don't receive notifications from comments of a user, in that post
     * @parameters: {hpid}
     * hpid: hidden post id (POST, NOT COMMENT)
     */
    this.noNotifyForThisPost = function(jObj,done)
    {
        this.post('nonotify.json.php?action=add',jObj,function(d) {
            done(d);
        });
    };

    /**
     * Restart to receive notifications from comments of a user, in that post
     * @parameters: {from, hpid}
     * from: fromid (users to "silent" notification)
     * hpid: hidden post id (POST, NOT COMMENT)
     */
    this.reNotifyFromUserInPost = function(jObj,done)
    {
        this.post('nonotify.json.php?action=del',jObj,function(d) {
            done(d);
        });
    };

    /**
     * Restart to receive notifications in this post
     * @parameters: {hpid}
     * hpid: hidden post id (POST, NOT COMMENT)
     */
    this.reNotifyForThisPost = function(jObj,done)
    {
        this.post('nonotify.json.php?action=del',jObj,function(d) {
            done(d);
        });
    };

    /**
     * Lurk that post
     * @parameters: {hpid}
     * hpid: hidden post id
     */
    this.lurkPost = function(jObj,done)
    {
        this.post('lurke.json.php?action=add',jObj,function(d) {
            done(d);
        });
    };

    /**
     * unlurk that post
     * @parameters: {hpid}
     * hpid: hidden post id
     */
    this.unlurkPost = function(jObj,done)
    {
        this.post('lurke.json.php?action=del',jObj,function(d) {
            done(d);
        });
    };

    /**
     * Bookmark that post
     * @parameters: {hpid}
     * hpid: hidden post id
     */
    this.bookmarkPost = function(jObj,done)
    {
        this.post('bookmark.json.php?action=add',jObj,function(d) {
            done(d);
        });
    };

    /**
     * unbookmark that post
     * @parameters: {hpid}
     * hpid: hidden post id
     */
    this.unbookmarkPost = function(jObj,done)
    {
        this.post('bookmark.json.php?action=del',jObj,function(d) {
            done(d);
        });
    };

    /**
     * close that post
     * @parameters: {hpid}
     * hpid: hidden post id
     */
    this.closePost = function(jObj,done)
    {
        this.post('post.json.php?action=close',jObj,function(d) {
            done(d);
        });
    };

    /**
     * open that post
     * @parameters: {hpid}
     * hpid: hidden post id
     */
    this.openPost = function(jObj,done)
    {
        this.post('post.json.php?action=open',jObj,function(d) {
            done(d);
        });
    };

    /**
     * set thumbs for post
     * @parameters;  {hpid, thumb}
     * hpid: hidden post id
     * vote: vote (-1,0,1)
     */
    this.thumbs = function(jObj, done)
    {
        this.post('thumbs.json.php',jObj, function(d) {
            done(d);
        });
    };

    /**
     * set thumbs for comments
     * @parameters;  {hcid, thumb}
     * hcid: hidden comment id
     * vote: vote (-1,0,1)
     */
    this.cthumbs = function(jObj, done)
    {
        this.post('thumbs.json.php',$.extend(jObj,{comment:true}), function(d) {
            done(d);
        });
    };

    /**
     * get revison for post
     * @parameters; {hpid, revNo}
     * hpid: hidden post id
     * revNo: revision number
     */
    this.getRevision = function(jObj, done)
    {
        this.post('revisions.json.php', $.extend({ truncate: N.isPostPage() ? 0 : 1 }, jObj), function(d) {
            done(d);
        });
    };

    /**
     * get revison for comment
     * @parameters; {hcid, revNo}
     * hcid: hidden comment id
     * revNo: revision number
     */
    this.getCommentRevision = function(jObj, done)
    {
        this.post('revisions.json.php',$.extend(jObj, {comment:true}), function(d) {
            done(d);
        });
    };
};

N.json.project = new N.json.project();

N.json.pm = function()
{
    var pp = '/pages/pm/';

    this.post = function(path, jObj,done)
    {
        return N.json.post(pp + path,jObj,done);
    };

    /**
     * Send pm to user
     * @parameters: { to, message, subject}
     * to: username recipient
     * message: the message
     */
    this.send = function(jObj,done)
    {
        this.post('send.json.php',jObj,function(d) {
            done(d);
        });
    };

    /**
     * Vote a message
     * @parameters: { pmid, thumb }
     * thumb: 1, -1, or 0 to take the vote back
     */
    this.thumbs = function(jObj,done)
    {
        this.post('thumbs.json.php',jObj,function(d) {
            done(d);
        });
    };

    /**
     * Delete a conversation
     * @parameters: { to, from}
     * to: toid
     * from: fromid
     */
    this.delConversation = function(jObj,done)
    {
        this.post('delete.json.php',jObj,function(d) {
            done(d);
        });
    };
};

N.json.pm = new N.json.pm();

N.html = function()
{
    this.pm = function(){};
    this.profile = function(){};
    this.project = function(){};
    this.search = function(){};

    this.eval = function(text)
    {
        var p = document.createElement('p');
        p.innerHTML = text;
        var scripts = p.getElementsByTagName('script');
        var code = '';
        for (var i = 0; i < scripts.length; i++)
        {
            code +=  scripts[i].innerHTML;
        }

        try{ eval(code); } catch(e){}
    };

    this.post = function(path,param,done)
    {
        $.ajax({
            type: 'POST',
            url: path,
            data: param,
            dataType: 'html'
        }).done(function(data) {
                done(data);
                N.reloadCaptcha();
                // MathJax loads async (jscssheaders.php): until it is there, skip it, as
                // it typesets the whole page once loaded; throwing here would skip the rest
                if (window.MathJax && MathJax.Hub)
                    MathJax.Hub.Queue(['Typeset',MathJax.Hub,'body']);
                N.html.eval(data);
                if (typeof initGist == 'function')
                    initGist();
                if (('PR' in window) && typeof window.PR.prettyPrint == 'function')
                    window.PR.prettyPrint (
                        (typeof N.getStaticData().prettyPrintCallbackName !== 'undefined' &&
                        typeof window[N.getStaticData().prettyPrintCallbackName] === 'function') ?
                            window[N.getStaticData().prettyPrintCallbackName] :
                            undefined
                    );
            });
    };

    /**
     * Gets the HTML list of notifications.
     * Set the 'doNotDelete' param to true if don't wanna reset
     * the counter.
     */
    this.getNotifications = function(done, doNotDelete)
    {
        // doNotDelete: true, or 'keepUnread' to get the unread ones, flagged, above the history,
        // leaving them unread until N.json.markNotificationRead
        var datJson = doNotDelete === 'keepUnread' ? { keepUnread: true } :
            ( typeof doNotDelete !== 'undefined' && doNotDelete === true ) ? { doNotDelete: true } : {};
        this.post('/pages/profile/notify.html.php', datJson, function(d) {
            done(d);
        });
        // trigger the notification change event in case someone clicks on the counter
        if (!doNotDelete)
            $(document).trigger ('nerdz_internal:set_count', [ 'notification', 0 ]);
    };

};

N.html = new N.html();

N.html.home = function() {
    var pp = '/pages/home/';
 
    this.post = function(path, jObj,done)
    {
        N.html.post(path,jObj,done);
    };

    /**
     * Return the homepage with only posts made by follwed users (10 post), starting from post number: lim
     * @parameters lim
     */
    this.getFollowedPostList = function(lim, done) {
        this.post(pp + 'home.html.php', {limit: !lim ? '0' : lim+",10", onlyfollowed: '1'}, function(d) {
            done(d);
        });
    };

    /**
     * Return the homepage with only posts made by follwed users (lim posts), starting from post with id = hpid
     * @parameters lim,hpid, done
     * hpid = {hpid, type = hpid type [project or profile]}
     */
    this.getFollowedPostListBeforeHpid = function(lim, hpid, type, done)
    {
        this.post(pp + 'home.html.php',{limit: lim ? lim : "10", onlyfollowed: '1', hpid: hpid, type: type}, function(d) {
            done(d);
        });
    };
};

N.html.home = new N.html.home();

N.html.profile = function()
{
    var pp = '/pages/profile/';

    this.post = function(path, jObj,done)
    {
        N.html.post(path,jObj,done);
    };

    /**
    * Get html code of comments (as defined in template)
    * @parameters: { hpid, start, num }
    * hpid: hidden post id
    */
    this.getComments = function(jObj,done)
    {
        this.post(pp + 'comments.html.php?action=show',jObj,function(d) {
            done(d);
        });
    };

    /**
    * Get html code of comments (as defined in template)
    * @parameters: { hpid, hcid }
    * hcid: hidden comment id
    * hpid: hidden post id
    */
    this.getCommentsAfterHcid = function(jObj,done)
    {
        this.post(pp + 'comments.html.php?action=show',jObj,function(d) {
            done(d);
        });
    };


    /**
     * Return the homepage with only posts made by follwed users (10 post), starting from post number: lim
     * @parameters lim
     */
    this.getFollowedHomePostList = function(lim, done)
    {
        this.post('/pages/home/home.html.php?action=profile',{limit: !lim ? '0' : lim+",10", onlyfollowed: '1'}, function(d) {
            done(d);
        });
    };

    /**
     * Return the homepage with only posts made by users with lang = lang (2 letters or *), starting from post number: lim
     * @parameters lim, lang
     */
    this.getByLangHomePostList = function(lim, lang, done)
    {
        this.post('/pages/home/home.html.php?action=profile',{limit: !lim ? '0' : lim+",10", lang: lang}, function(d) {
            done(d);
        });
    };

    /**
     * Return the homepage with only posts made by follwed users (lim posts), starting from post with id = hpid
     * @parameters lim,hpid
     */
    this.getFollowedHomePostListBeforeHpid = function(lim, hpid, done)
    {
        this.post('/pages/home/home.html.php?action=profile',{limit: lim ? lim : "10", onlyfollowed: '1',hpid:hpid}, function(d) {
            done(d);
        });
    };

    /**
     * Return the homepage with only posts made by users with lang = lang (2 letters or *), starting from post with id= hpid, and get lim posts
     * @parameters lim, lang, hpid
     */
    this.getByLangHomePostListBeforeHpid = function(lim, lang, hpid, done)
    {
        this.post('/pages/home/home.html.php?action=profile',{limit: lim ? lim : "10", lang: lang, hpid:hpid}, function(d) {
            done(d);
        });
    };

    /**
     * Get lim posts from profile id
     * @parameters: lim, id
     * id: user id
     * lim: number of posts
     */
    this.getPostList = function(lim, id, done)
    {
        this.post(pp + 'refresh.html.php',{limit: lim, id: id},function(d) {
            done(d);
        });
    };

    /**
     * Get lim posts from profile id with id < hpid
     * @parameters: lim, id
     * id: user id
     * lim: number of posts
     * hpid: hidden post id
     */
    this.getPostListBeforeHpid = function(lim, id, hpid, done)
    {
        this.post(pp + 'refresh.html.php',{limit: lim, id: id, hpid:hpid},function(d) {
            done(d);
        });
    };

    /**
    * Get post from profile (useful to show after edit complete!)
    * parsed
    * @Parameters: { hpid }
    */
    this.getPost = function(jObj,done)
    {
        this.post(pp + 'board.html.php?action=get', $.extend({ truncate: N.isPostPage() ? 0 : 1 }, jObj), function(d) {
            done(d);
        });
    };

    /**
    * Get comment from hcid (useful to show after edit complete!)
    * parsed
    * @Parameters: { hcid }
    */
    this.getComment = function(jObj,done)
    {
        this.post(pp + 'comments.html.php?action=get',jObj,function(d) {
            done(d);
        });
    };

};

N.html.profile = new N.html.profile();

N.html.project = function()
{
    var pp = '/pages/project/';

    this.post = function(path, jObj,done)
    {
        N.html.post(path,jObj,done);
    };

    /**
    * Get html code of comments (as defined in template)
    * @parameters: { hpid, start, num }
    * hpid: hidden post id
    */
    this.getComments = function(jObj,done)
    {
        this.post(pp + 'comments.html.php?action=show',jObj,function(d) {
            done(d);
        });
    };

    /**
    * Get html code of comments (as defined in template), newest after hcid
    * @parameters: { hpid, hcid }
    * hpid: hidden post id
    * hcid: comment hidden id
    */
    this.getCommentsAfterHcid = function(jObj,done)
    {
        this.post(pp + 'comments.html.php?action=show',jObj,function(d) {
            done(d);
        });
    };

    /**
     * Return the homepage with only posts made by follwed users (10 post), starting from post number: lim
     * @parameters lim
     */
    this.getFollowedHomePostList = function(lim, done)
    {
        this.post('/pages/home/home.html.php?action=project',{limit: !lim ? '0' : lim+",10", onlyfollowed: '1'}, function(d) {
            done(d);
        });
    };

    /**
     * Return the homepage with only posts made by users with lang = lang (2 letters or *), starting from post number: lim
     * @parameters lim, lang
     */
    this.getByLangHomePostList = function(lim, lang, done)
    {
        this.post('/pages/home/home.html.php?action=project',{limit: !lim ? '0' : lim+",10", lang: lang}, function(d) {
            done(d);
        });
    };

    /**
     * Return the homepage with only posts made by follwed users (lim posts), starting from post with id = hpid
     * @parameters lim, hpid
     */
    this.getFollowedHomePostListBeforeHpid = function(lim, hpid, done)
    {
        this.post('/pages/home/home.html.php?action=project',{limit: lim ? lim : "10", onlyfollowed: '1', hpid:hpid}, function(d) {
            done(d);
        });
    };

    /**
     * Return the homepage with only posts made by users with lang = lang (2 letters or *), starting from post with id=hpid, gets lim posts
     * @parameters lim, lang, hpid
     */
    this.getByLangHomePostListBeforeHpid = function(lim, lang, hpid, done)
    {
        this.post('/pages/home/home.html.php?action=project',{limit: lim ? lim : "10", lang: lang, hpid:hpid}, function(d) {
            done(d);
        });
    };

    /**
    * Get post from project (useful to show after edit complete!)
    * parsed
    * @Parameters: { hpid }
    */
    this.getPost = function(jObj,done)
    {
        this.post(pp + 'board.html.php?action=get', $.extend({ truncate: N.isPostPage() ? 0 : 1 }, jObj), function(d) {
            done(d);
        });
    };

    /**
    * Get comment from hcid (useful to show after edit complete!)
    * parsed
    * @Parameters: { hcid }
    */
    this.getComment = function(jObj,done)
    {
        this.post(pp + 'comments.html.php?action=get',jObj,function(d) {
            done(d);
        });
    };



    /**
     * Get lim posts from project id
     * @parameters: lim, id
     * id: project id
     * lim: number of posts
     */
    this.getPostList = function(lim, id, done)
    {
        this.post(pp + 'refresh.html.php',{limit: lim, id:id},function(d) {
            done(d);
        });
    };

    /**
     * Get lim posts from project id with id < hpid
     * @parameters: lim, id
     * id: project id
     * lim: number of posts
     * hpid: hidden post id
     */
    this.getPostListBeforeHpid = function(lim, id, hpid, done)
    {
        this.post(pp + 'refresh.html.php',{limit: lim, id:id, hpid:hpid},function(d) {
            done(d);
        });
    };
};

N.html.project = new N.html.project();

N.html.pm = function()
{
    var pp = '/pages/pm/';

    this.post = function(path, jObj,done)
    {
        N.html.post(pp + path,jObj,done);
    };

    /**
     * get conversation from and to ID
     * @parameters: { from, to, start, num }
     * to: toid
     * from: fromid
     */
    this.getConversation = function(jObj,done)
    {
        this.post('read.html.php?action=conversation',jObj,function(d) {
            done(d);
        });
        // trigger the pm count change if a conversation is being fetched
        if (jObj.start === 0)
            $(document).trigger ('nerdz_internal:set_count', [ 'pm', 0 ]);
    };

    /**
     * get conversation after pmid from and to IDs
     * @parameters: { from, to, pmid }
     * to: toid
     * from: fromid
     * pmid: id of last read pm
     */
    this.getConversationAfterPmid = function(jObj,done)
    {
        this.post('read.html.php?action=conversation',jObj,function(d) {
            done(d);
        });
    };

    /**
     * get the list of new Pmss
     */
    this.getNotifications = function(done)
    {
        this.post('notify.html.php',{},function(d) {
            done(d);
        });
    };

    /**
     * get inbox
     */
    this.getInbox = function(done)
    {
        this.post('inbox.html.php',{},function(d) {
            done(d);
        });
    };

    /**
     * get send form of pm
     */
    this.getForm = function(done)
    {
        this.post('form.html.php',{},function(d) {
            done(d);
        });
    };
};

N.html.pm = new N.html.pm();

N.html.search = function()
{
    var pp = '/pages/search/';

    this.post = function(path, jObj,done)
    {
        N.html.post(pp + path,jObj,done);
    };

    /**
     * @Parameters: num, q
     * q:query string
     * num: number of posts
     * returns n <= num posts matching q
     */
    this.globalPosts = function(num, q, done) {
        this.post('posts.html.php',{q:q, limit: num},function(d) {
            done(d);
        });
    };

    /**
     * @Parameters: num, q, hpid, done, type
     * q:query string
     * num: number of posts
     * hpid: hidden post id
     * type: profile or project, the kind of the post hpid (the list can have both)
     * returns n <= num posts matching q with id < hpid
     */
    this.globalPostsBeforeHpid = function(num, q, hpid, done, type)
    {
        this.post('posts.html.php',{q: q, hpid: hpid, limit: num, type: type},function(d) {
                done(d);
        });
    };

    /**
     * @Parameters: num, q
     * q:query string
     * num: number of posts
     * returns n <= num posts matching q
     */
    this.globalProfilePosts = function(num, q, done)
    {
        this.post('posts.html.php?action=profile',{q:q, limit: num},function(d) {
            done(d);
        });
    };

    /**
     * @Parameters: num, q, hpid, done, type
     * q:query string
     * num: number of posts
     * hpid: hidden post id
     * type: profile or project, the kind of the post hpid (the list can have both)
     * returns n <= num posts matching q with id < hpid
     */
    this.globalProfilePostsBeforeHpid = function(num, q, hpid, done, type)
    {
        this.post('posts.html.php?action=profile',{q: q, hpid: hpid, limit: num, type: type},function(d) {
                done(d);
        });
    };

    /**
     * @Parameters: num, q
     * q:query string
     * num: number of posts
     * returns n <= num posts matching q
     */
    this.globalProjectPosts = function(num, q ,done)
    {
        this.post('posts.html.php?action=project',{q:q, limit: num},function(d) {
            done(d);
        });
    };

    /**
     * @Parameters: num, q, hpid, done, type
     * q:query string
     * num: number of posts
     * hpid: hidden post id
     * type: profile or project, the kind of the post hpid (the list can have both)
     * returns n <= num posts matching q with id < hpid
     */
    this.globalProjectPostsBeforeHpid = function(num, q, hpid, done, type)
    {
        this.post('posts.html.php?action=project', {q: q, hpid: hpid, limit: num, type: type},function(d) {
            done(d);
        });
    };

    /**
     * @Parameters: num, q, id
     * q:query string
     * id: project id
     * num: number of posts
     * return n <= limit posts matching q on profile id
     */
    this.specificProfilePosts = function(num, q, id, done)
    {
        this.post('posts.html.php?action=profile&specific=1',{q: q, limit: num, id:id},function(d) {
            done(d);
        });
    };

    /**
     * @Parameters: num, q, id, hpid
     * q:query string
     * id: profile id
     * num: number of posts
     * hpid: hidden post id
     * return n <= limit posts matching q on profile id with id < hpid
    */
    this.specificProfilePostsBeforeHpid = function(num, q, id, hpid, done)
    {
        this.post('posts.html.php?action=profile&specific=1',{q: q, hpid: hpid, limit: num, id:id},function(d) {
            done(d);
        });
    };

    /**
     * @Parameters: num, q, id
     * q:query string
     * id: project id
     * num: number of posts
     * return n <= limit posts matching q on project id
     */
    this.specificProjectPosts = function(num, q, id,done)
    {
        this.post('posts.html.php?action=project&specific=1',{q: q, limit: num, id:id},function(d) {
            done(d);
        });
    };

    /**
     * @Parameters: num, q, hpid, id
     * q:query string
     * id: project id
     * num: number of posts
     * hpid: hidden post id
     * return n <= limit posts matching q on project id with id < hpid
    */
    this.specificProjectPostsBeforeHpid = function(num, q, id, hpid, done)
    {
        this.post('posts.html.php?action=project&specific=1',{q: q, hpid: hpid, limit: num, id:id},function(d) {
            done(d);
        });
    };
};

N.html.search = new N.html.search();

$(document).ready(function() {
    N.reloadCaptcha();
    if (typeof initGist == 'function')
            initGist();

    // if we're not logged in, we are done.
    if (!N.isLoggedIn())
        return;

    // useful stuff for the notifications and pms
    var lastCounters = { pm: 0, notification: 0 },
        handleUpdate = function (context, value) {
            var parsed = parseInt (value, 10);
            if (!isNaN (value))
            {
                if (lastCounters[context] !== parsed)
                    $(document).trigger ('nerdz:' + context, [ parsed, lastCounters[context] ]);
                lastCounters[context] = parsed;
            }
        };

    // register the DOM event handlers that will handle new notifications and PMs
    var updateTitle = function (schar, echar, counter, prev) {
        var target = schar + counter + echar + ' ';
        if (counter > 0 && prev === 0)
            // give priority to the PMs
            if (schar === '(' && lastCounters.pm !== 0)
            {
                var pos = document.title.indexOf (']') + 1; // + 1 gets the space too
                document.title = document.title.substr (0, pos + 1) + target + document.title.substr (pos);
            }
            else
                document.title = target + document.title;
        else
            document.title = document.title.replace (
                new RegExp ('\\' + schar + '\\d+\\' + echar + '\\s'),
                counter > 0 ? target : ''
            );
    };

    $(document).on ('nerdz:notification.nerdz', function (e, counter, prev) {
        updateTitle ('(', ')', counter, prev);
    }).on ('nerdz:pm.nerdz', function (e, counter, prev) {
        updateTitle ('[', ']', counter, prev);
    }).on ('nerdz_internal:set_count.nerdz', function (e, context, target) {
        // internal event, should not be used outside of this class.
        handleUpdate (context, target);
    });


    var $pmCounter = $('#pmcounter'), $notifyCounter = $('#notifycounter');

    // The counters follow the API's live stream of notifications (a websocket): every event
    // refreshes them at once. Without the stream (not configured, no WebSocket, the API is
    // down) they are polled as before, until the stream is back.
    // The stream announces the new notifications and, with the subprotocol nerdz.read, the ones
    // read in another tab or in the app. In case an event is lost (the API restarting) the
    // counters are refreshed also when the page is shown again, and every 2 minutes.
    // It keeps the user online too (the subprotocol nerdz.online), on the device of this page
    // (nerdz.mobile or nerdz.desktop), and says who is online among the followed users
    // (nerdz.presence) to the pages that show them (N.presence). The online ping runs once,
    // for what only the website knows (appear offline, IP, browser), then only while polling.
    // In the pages with posts it says when there are new ones, and new comments (nerdz.feed, N.feed).

    // sets the user online: every 60 seconds while polling
    var updateOnlineStatus = function() {
        N.json.post ('/pages/profile/online.json.php', { device: N.device }, function(){});
    },
    updatePresence = function() {
        N.json.post ('/pages/profile/following-online.json.php', {}, function (obj) {
            // the stream may have connected meanwhile: it knows better
            if (obj.status === 'ok' && !live)
                N.presence.update (obj.message);
        });
    };
    // an iPad says it is a Mac: no Mac has a touch screen
    if (/Macintosh/.test (navigator.userAgent) && navigator.maxTouchPoints > 1)
        N.device = 'mobile';
    updateOnlineStatus();

    var updatePmCounter = function() {
            N.json.post ('/pages/pm/notify.json.php', {}, function (obj) {
                var sval = obj.status === 'ok' ? obj.message : '0';
                $pmCounter.html (sval);
                handleUpdate ('pm', sval);
            });
        },
        updateNotifyCounter = function() {
            N.json.post ('/pages/profile/notify.json.php', {}, function (obj) {
                $notifyCounter.html (obj.message);
                handleUpdate ('notification', obj.message);
            });
        };
    updatePmCounter();
    updateNotifyCounter();

    // liveOff: the stream can't work on this page (not configured, logged out): no more attempts
    var polls = [], live = null, liveRetry = 0, liveTimer = null, liveOff = false, refreshTimers = {},
        startPolling = function() {
            if (!polls.length)
                polls = [ setInterval (updatePmCounter, 16000), setInterval (updateNotifyCounter, 12000), setInterval (updateOnlineStatus, 60000) ];
            if (N.presence.shown() && polls.length === 3)
                polls.push (setInterval (updatePresence, 60000));
        },
        stopPolling = function() {
            $.each (polls, function (i, id) { clearInterval (id); });
            polls = [];
        },
        // several events at once (a comment notifies the post's followers in one go) are one request
        refreshSoon = function (what) {
            if (refreshTimers[what])
                return;
            refreshTimers[what] = setTimeout (function() {
                refreshTimers[what] = null;
                (what === 'pm' ? updatePmCounter : updateNotifyCounter)();
            }, 300);
        },
        refreshAll = function() {
            refreshSoon ('pm');
            refreshSoon ('notification');
        },
        reconnectLater = function() {
            // 2, 4, 8 … seconds, at most 5 minutes
            var delay = Math.min (300, Math.pow (2, ++liveRetry)) * 1000;
            clearTimeout (liveTimer);
            liveTimer = setTimeout (connectLive, delay);
        },
        connectLive = function() {
            if (live || liveOff || typeof WebSocket === 'undefined')
                return;
            $.ajax ({ type: 'POST', url: '/pages/profile/stream.json.php', dataType: 'json' }).done (function (d) {
                if (!d || d.status !== 'ok' || !d.message || !d.message.url || !d.message.token) {
                    // not configured, or the session ended: polling only, no more attempts
                    if (d && (d.message === 'disabled' || d.message === 'logged_out')) {
                        liveOff = true;
                        return;
                    }
                    reconnectLater();
                    return;
                }
                var ws, opened = false, protocols = [ 'nerdz', 'nerdz.online', 'nerdz.' + N.device, 'nerdz.read' ];
                if (N.presence.shown())
                    protocols.push ('nerdz.presence');
                if (N.feed.shown())
                    protocols.push ('nerdz.feed');
                try {
                    // nerdz.online: keep the user online; nerdz.read: the read events too
                    ws = new WebSocket (d.message.url, protocols.concat ('access_token.' + d.message.token));
                } catch (e) {
                    reconnectLater();
                    return;
                }
                live = ws;
                ws.onopen = function() {
                    opened = true;
                    liveRetry = 0;
                    stopPolling();
                    if (N.feed.shown())
                        N.feed.connected (function (message) { ws.send (JSON.stringify (message)); });
                    // what arrived while connecting
                    refreshAll();
                };
                ws.onmessage = function (e) {
                    var data;
                    try {
                        data = JSON.parse (e.data).data;
                    } catch (ignore) {
                        return;
                    }
                    if (!data || data.type === 'ping')
                        return;
                    if (data.type === 'presence') {
                        N.presence.update (data.online);
                        return;
                    }
                    if (data.type === 'feed') {
                        N.feed.event (data);
                        return;
                    }
                    // a new notification or PM, or one read elsewhere ({type: 'read', what: 'notification' | 'pm'})
                    refreshSoon (data.type === 'pm' || (data.type === 'read' && data.what === 'pm') ? 'pm' : 'notification');
                };
                ws.onclose = function() {
                    if (live !== ws)
                        return;
                    live = null;
                    N.feed.disconnected();
                    startPolling();
                    if (opened)
                        refreshAll(); // events in between are lost
                    reconnectLater();
                };
            }).fail (reconnectLater);
        };

    startPolling();
    connectLive();
    // the stream says only what is new: what was read elsewhere shows when the page is shown again
    setInterval (function() {
        if (live) {
            refreshAll();
            N.feed.refresh();
        }
    }, 120000);
    $(document).on ('visibilitychange.nerdz', function() {
        if (document.visibilityState !== 'visible')
            return;
        if (live)
            refreshAll();
        else if (liveRetry) {
            // back on the page: try the stream now rather than at the end of the backoff
            clearTimeout (liveTimer);
            connectLive();
        }
    });
});


/*
 * Who is online among the followed users, live, in the home page. The templates place the list,
 * .presence-list, with an item for each user: data-id, data-username, and the classes online,
 * mobile and desktop, that say if they are online and on what (both, or none when it is not known).
 * How they look is up to the template. .presence-count is the number of the ones online.
 *
 * The API's stream sends the whole list of who is online whenever it changes; the page asks the
 * website for it while it is not connected.
 */
N.presence = new (function() {
    // the online ones first, then by name, as the page does (pages/main.php)
    var sort = function ($list) {
        var key = function (item) {
                return ($(item).hasClass ('online') ? '0' : '1') + $(item).attr ('data-username').toLowerCase();
            },
            before = $list.children().get(),
            after = before.slice().sort (function (a, b) {
                var x = key (a), y = key (b);
                return x < y ? -1 : x > y ? 1 : 0;
            });
        // moved only when needed: it would drop the focus and restart the animations
        if (after.some (function (item, i) { return item !== before[i]; })) {
            var focused = document.activeElement;
            $list.append (after);
            if (focused && focused !== document.activeElement && $.contains ($list[0], focused))
                focused.focus ({ preventScroll: true });
        }
    };

    // whether the page has the list
    this.shown = function() {
        return $('.presence-list').length > 0;
    };

    // online: [{id, devices: ['mobile', 'desktop']}], all the followed users that are online
    this.update = function (online) {
        var devices = {};
        $.each (online || [], function (i, user) {
            devices[user.id] = user.devices || [];
        });
        $('.presence-list').each (function() {
            var $list = $(this);
            $list.children ('[data-id]').each (function() {
                var on = devices[$(this).data ('id')];
                $(this).toggleClass ('online', !!on)
                    .toggleClass ('mobile', !!on && on.indexOf ('mobile') !== -1)
                    .toggleClass ('desktop', !!on && on.indexOf ('desktop') !== -1);
            });
            $('.presence-count').text ($list.children ('.online').length);
            // not under the mouse, that is about to press one of them
            $list.off ('mouseleave.presence');
            if ($list.is (':hover'))
                $list.one ('mouseleave.presence', function() { sort ($list); });
            else
                sort ($list);
        });
    };
})();


/*
 * The new posts of the home, of the profiles and of the projects, and the new comments below the
 * posts that have them open, live; and the ones that are edited, or deleted. The API's stream says
 * what happened (nerdz.feed), and the page asks the website for it.
 *
 * The posts are the div[data-hpid] of #postlist, with data-type (profile or project); the comments
 * are the div[data-hcid] of the div[id^="commentlist"] of the post, followed by the block with
 * form.frmcomment. The template says how to load the first page of a list: N.feed.home (load, done),
 * for the home and for the boards, the ones with data-location profile or project in #postlist (and
 * data-id). A post has its author and date in .nerdz_from, and its text in .nerdz_message or .news.
 *
 * The new posts are shown at once to who is at the top of the page. To who reads further down, or
 * writes, a button .feed-new above #postlist says that they are there: how it looks is up to the
 * template. While the page is hidden nothing is asked: it catches up when it is shown.
 */
N.feed = new (function() {
    var self = this, send = null, wasConnected = false, watched = '', watchTimer = null, timers = {},
        missed = false, // something new may have come while the page was hidden
        load = null, done = null, generation = 0, checking = 0, again = false, $waiting = null;

    var visible = function() {
            return document.visibilityState !== 'hidden';
        },
        $posts = function() {
            return $('#postlist').children ('div[data-hpid]');
        },
        idOf = function (post) {
            return $(post).attr ('data-type') + $(post).attr ('data-hpid');
        },
        // several events at once are one request
        soon = function (key, f) {
            if (!timers[key])
                timers[key] = setTimeout (function() {
                    timers[key] = null;
                    f();
                }, 300);
        };

    // whether the page has posts
    this.shown = function() {
        return $('#postlist').length > 0;
    };

    var kindOf = { profile: 'user', project: 'project' },
        // the posts of the event on the page: one, unless the page shows it twice
        $postsOf = function (event) {
            return $('#postlist').find ('div[data-hpid][data-type]').filter (function() {
                return kindOf[$(this).attr ('data-type')] === event.kind && Number ($(this).attr ('data-hpid')) === event.hpid;
            });
        },
        // whether the event is about the list on screen: the home has every board
        listed = function (event) {
            var $list = $('#postlist'), kind = kindOf[$list.attr ('data-location')];
            return !kind || (kind === event.kind && Number ($list.attr ('data-id')) === event.board);
        };

    /* The home, and the boards */

    // load (function (html) {}) asks for the first page of the posts on screen, done() is called after
    // new ones are added. The template calls it when it has shown them, and with null when it is
    // about to show others.
    this.home = function (loadPosts, added) {
        generation++;
        load = loadPosts;
        done = added;
        $waiting = null;
        button();
    };

    // the posts of $page that are not in the list, and are newer than one that is: the ones
    // after them were not loaded yet. All of them, when it has nothing in common with the list.
    var newOf = function ($page) {
            var known = {}, last = -1;
            $posts().each (function() { known[idOf (this)] = true; });
            $page.each (function (i) { if (known[idOf (this)]) last = i; });
            return $page.filter (function (i) {
                return !known[idOf (this)] && (last === -1 || i < last);
            });
        },
        writing = function() {
            var focused = document.activeElement;
            return !!focused && /^(TEXTAREA|INPUT|SELECT)$/.test (focused.tagName) && $.contains ($('#postlist')[0], focused);
        },
        // the posts of the list that are not in $page, its first page, among the ones that are:
        // they were deleted
        dropMissing = function ($page) {
            var inPage = {}, $list = $posts(), first = -1, last = -1;
            $page.each (function() { inPage[idOf (this)] = true; });
            $list.each (function (i) {
                if (inPage[idOf (this)]) {
                    first = first === -1 ? i : first;
                    last = i;
                }
            });
            $list.each (function (i) {
                if (i > first && i < last && !inPage[idOf (this)])
                    drop ($(this));
            });
        },
        // a post that is no longer there. Not from under who writes a comment to it, or edits it.
        drop = function ($post) {
            var written = $post.find ('textarea').filter (function() { return $.trim ($(this).val()) !== ''; }).length > 0;
            if (!written && !$.contains ($post[0], document.activeElement))
                $post.remove();
        },
        button = function() {
            var $button = $('.feed-new'), n = $waiting ? newOf ($waiting).length : 0;
            if (!n) {
                $button.remove();
                return;
            }
            if (!$button.length)
                $button = $('<div class="feed-new" role="status"><button type="button"></button></div>').insertBefore ('#postlist');
            // with a whole page of them, there may be more
            $button.children().text (N.media.lang ('NEW_POSTS', 'New posts') + (n < $waiting.length ? ' (' + n + ')' : ''));
        },
        show = function() {
            var $page = $waiting, $list = $('#postlist'), $new = newOf ($page);
            $waiting = null;
            button();
            if (!$new.length)
                return;
            if ($new.length === $page.length)
                // others may be missing in between: the list starts again
                $list.empty().append ($page);
            else {
                // each one before the post that follows it, from the last
                var $next = null;
                $($page.get().reverse()).each (function() {
                    var id = idOf (this), $same = $posts().filter (function() { return idOf (this) === id; });
                    if ($same.length)
                        $next = $same.first();
                    else if ($next) {
                        $next.before (this);
                        $next = $posts().filter (function() { return idOf (this) === id; }).first();
                    }
                });
            }
            if (done)
                done();
        },
        check = function() {
            if (!load)
                return;
            // a request that failed says nothing: after a while it is given up
            if (Date.now() - checking < 30000) {
                again = true;
                return;
            }
            var asked = generation;
            checking = Date.now();
            load (function (html) {
                checking = 0;
                if (asked === generation) {
                    var $page = $($.parseHTML (html || '', document, true)).filter ('div[data-hpid]');
                    dropMissing ($page);
                    $waiting = newOf ($page).length ? $page : null;
                    if ($waiting && $(window).scrollTop() <= 8 && !writing())
                        show();
                    else
                        button();
                }
                if (again) {
                    again = false;
                    check();
                }
            });
        };

    $(document).on ('click', '.feed-new button', function() {
        if ($waiting)
            show();
        $('html, body').animate ({ scrollTop: 0 }, 200);
    });

    // the post was edited: its new text, and date. Its comments stay as they are.
    var edited = function (event) {
            $postsOf (event).each (function() {
                var $post = $(this), api = N.html[$post.attr ('data-type')];
                api.getPost ({ hpid: event.hpid }, function (html) {
                    var $new = $($.parseHTML (html || '', document, true)), some = false;
                    // the user is changing or deleting it
                    if ($post.find ('.edit-form, .delete-confirm').not ('div[id^="commentlist"] *').length)
                        return;
                    $.each (['.nerdz_from', '.nerdz_message, .news'], function (i, part) {
                        var own = function ($in) { return $in.find (part).not ('div[id^="commentlist"] *, .matched-comments *').first(); },
                            $part = own ($new);
                        if ($part.length) {
                            own ($post).replaceWith ($part);
                            some = true;
                        }
                    });
                    if (some && done)
                        done();
                });
            });
        },
        deleted = function (event) {
            // on the page of the post it stays: there is nothing else
            if (load)
                $postsOf (event).each (function() { drop ($(this)); });
            if ($waiting) {
                $waiting = $waiting.filter (function() {
                    return kindOf[$(this).attr ('data-type')] !== event.kind || Number ($(this).attr ('data-hpid')) !== event.hpid;
                });
                if (!$waiting.length)
                    $waiting = null;
                button();
            }
        };

    /* The comments */

    // the lists of comments on the page, with their form
    var $lists = function() {
            return $('#postlist div[id^="commentlist"]').filter (function() { return $(this).find ('form.frmcomment').length > 0; });
        },
        $postOf = function ($list) {
            return $list.closest ('div[data-hpid][data-type]');
        },
        // the user is changing or deleting it
        busy = function (comment) {
            return $(comment).find ('form, .delete-confirm, .delcommentyes').length > 0 || $.contains (comment, document.activeElement);
        };

    // Adds to $list, the div[id^="commentlist"] of a post, the comments it has not got. The last ones
    // are replaced: the next comment of their author is appended to them. Then calls then().
    this.comments = function ($list, then) {
        var $post = $postOf ($list), hpid = $post.data ('hpid'), api = N.html[$post.attr ('data-type')],
            $shown = $list.children ('div[data-hcid]'), after = $shown.length > 1 ? Number ($shown.eq (-2).attr ('data-hcid')) : 0,
            add = function (html) {
                var $all = $($.parseHTML (html || '', document, true)),
                    total = parseInt ($all.filter ('.commentcount').text(), 10),
                    $form = $list.find ('form.frmcomment').first().parent(), sent = {};
                // no comments at all: the answer is empty
                if (isNaN (total) && !$list.children ('div[data-hcid]').length)
                    total = 0;
                $all.filter ('div[data-hcid]').each (function() { sent[$(this).attr ('data-hcid')] = true; });
                // it has every comment after that one: the others were deleted
                if (after && !$.isEmptyObject (sent))
                    $list.children ('div[data-hcid]').filter (function() {
                        return Number ($(this).attr ('data-hcid')) > after && !sent[$(this).attr ('data-hcid')] && !busy (this);
                    }).remove();
                $all.filter ('div[data-hcid]').each (function() {
                    var hcid = $(this).attr ('data-hcid'),
                        $old = $list.children ('div[data-hcid]').filter (function() { return $(this).attr ('data-hcid') === hcid; });
                    if (!$old.length)
                        $form.before (this);
                    else if (!busy ($old[0]))
                        $old.replaceWith (this);
                });
                if (!isNaN (total))
                    $post.find ('.showcomments').first().text (function (i, text) {
                        return text.replace (/\(\d+\)/, '(' + total + ')');
                    });
                if (then)
                    then();
            };
        if (!api || !hpid)
            return;
        if (after)
            api.getCommentsAfterHcid ({ hpid: hpid, hcid: after }, add);
        else
            api.getComments ({ hpid: hpid, start: 0, num: 10, forceNoForm: true }, add);
    };

    var $listsOf = function (event) {
            return $lists().filter (function() { return $postsOf (event).is ($postOf ($(this))); });
        },
        // a comment is new, or changed: the last ones are asked for together, an older one alone
        commented = function (event) {
            $listsOf (event).each (function() {
                var $list = $(this), $shown = $list.children ('div[data-hcid]'),
                    $old = $shown.slice (0, -2).filter (function() { return Number ($(this).attr ('data-hcid')) === event.hcid; });
                if (!$old.length) {
                    soon (event.kind + event.hpid, function() { self.comments ($list); });
                    return;
                }
                N.html[$postOf ($list).attr ('data-type')].getComment ({ hcid: event.hcid }, function (html) {
                    var $new = $($.parseHTML (html || '', document, true)).filter ('div[data-hcid]');
                    if ($new.length && !busy ($old[0]))
                        $old.replaceWith ($new);
                });
            });
        },
        uncommented = function (event) {
            $listsOf (event).each (function() {
                var $list = $(this);
                $list.children ('div[data-hcid]').filter (function() {
                    return Number ($(this).attr ('data-hcid')) === event.hcid && !$.contains (this, document.activeElement);
                }).remove();
                // how many are left
                soon (event.kind + event.hpid, function() { self.comments ($list); });
            });
        },
        // tells the API the posts whose comments are open, when they change
        watch = function() {
            var posts = !visible() ? [] : $lists().map (function() {
                    var $post = $postOf ($(this));
                    return { kind: kindOf[$post.attr ('data-type')], hpid: Number ($post.attr ('data-hpid')) };
                }).get(),
                now = JSON.stringify (posts);
            if (send && now !== watched) {
                watched = now;
                send ({ watch: posts });
            }
        };

    // asks for what is new: the events may have been lost
    this.refresh = function() {
        if (!visible()) {
            missed = true;
            return;
        }
        missed = false;
        check();
        $lists().each (function() { self.comments ($(this)); });
    };

    /* The stream */

    this.event = function (event) {
        if (!visible()) {
            missed = true;
            return;
        }
        if (event.what === 'post' && listed (event))
            soon ('posts', check);
        else if (event.what === 'post_edit')
            edited (event);
        else if (event.what === 'post_delete')
            deleted (event);
        else if (event.what === 'comment')
            commented (event);
        else if (event.what === 'comment_delete')
            uncommented (event);
    };

    this.connected = function (sender) {
        send = sender;
        watched = '[]';
        watch();
        if (wasConnected)
            self.refresh();
        wasConnected = true;
    };

    this.disconnected = function() {
        send = null;
    };

    $(document).ready (function() {
        if (!N.isLoggedIn() || !self.shown() || typeof MutationObserver === 'undefined')
            return;
        new MutationObserver (function() {
            clearTimeout (watchTimer);
            watchTimer = setTimeout (watch, 200);
        }).observe ($('#postlist')[0], { childList: true, subtree: true });
        $(document).on ('visibilitychange.nerdzfeed', function() {
            // what came while hidden first: from here on the stream tells
            watch();
            if (visible() && missed)
                self.refresh();
        });
    });
})();


/*
 * The media host (nerdzeu/nerdz-media): the user's images and videos, uploaded to its API with a
 * token the website issues (pages/media/token.json.php: it can only upload, list and delete the
 * user's own media), and served by Config MEDIA_URL. The templates only place the controls:
 *
 * - a button .media-upload uploads into the textarea of data-refto (a selector), or else into
 *   the textarea of its form, and puts the file in the message: an image as Markdown, a video
 *   as its link alone on its line (the site embeds it). Files dropped on that textarea, or
 *   pasted in it, are uploaded too;
 * - #media-manager is the page of the user's media (media.php): it lists them in its
 *   .media-grid, newest first (.media-more loads the older ones), and a .media-upload in it, or
 *   the files dropped on it, add new ones;
 * - .avatar-box is the user's profile picture: its img, a button .avatar-upload that changes it,
 *   a button .avatar-remove that puts the default one, and .avatar-status, what is happening. A
 *   button .avatar-edit shows and hides its .avatar-menu, that holds the others. The other
 *   pictures of the user in the page follow.
 *
 * The strings are the template's (N.getLangData), English when the template has not got them.
 */
N.media = new (function() {
    var self = this, token = null, waiting = [];

    // whether the user can upload (pages/common/jscssheaders.php): the forms built in JS show the
    // button only then, the ones of the templates have {if="$media_b"}
    this.enabled = function() {
        return window.N.mediaEnabled === true;
    };

    var lang = function (key, english) {
        var l = N.getLangData();
        return typeof l[key] === 'string' && l[key] !== '' ? l[key] : english;
    };
    this.lang = lang;

    // the address of the media host and a token, until a minute before it expires; fresh: a new one
    this.token = function (done, fresh) {
        if (!fresh && token && token.until > Date.now())
            return done (token);
        waiting.push (done);
        if (waiting.length > 1)
            return;
        $.ajax ({ type: 'POST', url: '/pages/media/token.json.php', dataType: 'json' }).always (function (d) {
            var m = d && d.status === 'ok' ? d.message : null, t = null;
            if (m && m.url && m.token) {
                t = token = {
                    url: m.url, token: m.token, until: Date.now() + Math.max (0, (m.expires_in || 0) - 60) * 1000,
                    maxImage: (m.max_image_mb || 20) * 1048576, maxVideo: (m.max_video_mb || 100) * 1048576
                };
            }
            var w = waiting;
            waiting = [];
            $.each (w, function (i, f) { f (t, d); });
        });
    };

    // a request to the media host: done (error message or null, data). An expired token (401)
    // is renewed once.
    this.request = function (method, path, body, done, progress, renewed) {
        self.token (function (t, d) {
            if (!t)
                return done (d && d.message === 'disabled' ? lang ('MEDIA_DISABLED', 'The upload of media is not available') : lang ('ERROR', 'Error'));
            var xhr = new XMLHttpRequest();
            xhr.open (method, t.url + path);
            xhr.setRequestHeader ('Authorization', 'Bearer ' + t.token);
            if (progress && xhr.upload)
                xhr.upload.onprogress = function (e) {
                    if (e.lengthComputable)
                        progress (e.loaded / e.total);
                };
            xhr.onload = function() {
                var r = null;
                try { r = JSON.parse (xhr.responseText); } catch (e) { r = null; }
                if (xhr.status === 401 && !renewed) {
                    token = null;
                    return self.request (method, path, body, done, progress, true);
                }
                if (!r || !r.success)
                    return done ((r && r.humanMessage) || lang ('ERROR', 'Error') + ' (' + xhr.status + ')');
                done (null, r.data);
            };
            xhr.onerror = function() { done (lang ('ERROR', 'Error')); };
            xhr.send (body || null);
        }, renewed);
    };

    // uploads file: progress (fraction sent) while it is sent, processing() while a video is
    // converted; done (error, media) once it is ready
    this.upload = function (file, progress, processing, done) {
        self.token (function (t) {
            if (t) {
                var video = /^video\//.test (file.type || ''), max = video ? t.maxVideo : t.maxImage;
                if (file.size > max)
                    return done (file.name + ': ' + lang ('MEDIA_TOO_LARGE', 'too large') + ' (max ' + Math.round (max / 1048576) + ' MB)');
            }
            var fd = new FormData();
            fd.append ('file', file);
            self.request ('POST', '', fd, function (err, m) {
                if (err)
                    return done (err);
                if (m.status !== 'processing')
                    return done (null, m);
                if (processing)
                    processing (m);
                self.wait (m.id, done);
            }, progress);
        });
    };

    // done (error, media) once the video id is converted
    this.wait = function (id, done) {
        var poll = function() {
            self.request ('GET', '/' + encodeURIComponent (id), null, function (err, m) {
                if (err)
                    return done (err);
                if (m.status === 'processing')
                    return setTimeout (poll, 3000);
                if (m.status !== 'ready')
                    return done (m.error || lang ('ERROR', 'Error'));
                done (null, m);
            });
        };
        setTimeout (poll, 2000);
    };

    this.list = function (older, done) {
        self.request ('GET', '?n=24' + (older ? '&older=' + encodeURIComponent (older) : ''), null, done);
    };

    this.remove = function (id, done) {
        self.request ('DELETE', '/' + encodeURIComponent (id), null, done);
    };

    // what a message says to show m: an image in Markdown, a video as its link (an embed)
    this.markdown = function (m) {
        return m.type === 'video' ? m.url : '![](' + m.url + ')';
    };

    // puts text in the textarea at the caret, as a paragraph of its own (a video's link must be
    // alone on its line to be embedded)
    this.insert = function ($ta, text) {
        var el = $ta[0], v = el.value,
            s = typeof el.selectionStart === 'number' ? el.selectionStart : v.length,
            e = typeof el.selectionEnd === 'number' ? el.selectionEnd : s,
            before = v.slice (0, s).replace (/[ \t]+$/, ''), after = v.slice (e).replace (/^[ \t]+/, ''),
            pre = before === '' ? '' : (/\n\n$/.test (before) ? '' : (/\n$/.test (before) ? '\n' : '\n\n')),
            post = after === '' ? '' : (/^\n\n/.test (after) ? '' : (/^\n/.test (after) ? '\n' : '\n\n'));
        el.value = before + pre + text + post + after;
        var pos = (before + pre + text).length;
        if (el.setSelectionRange)
            el.setSelectionRange (pos, pos);
        $ta.trigger ('input').trigger ('focus');
    };

    // uploads the files one after the other: each (error, media) for each, end() at the end;
    // status (text) says what is happening, '' when done
    this.uploadAll = function (files, status, each, end) {
        var list = $.makeArray (files), n = list.length, i = 0;
        var next = function() {
            if (i >= n) {
                status ('');
                return end && end();
            }
            var file = list[i++], label = (n > 1 ? i + '/' + n + ' ' : '');
            status (label + lang ('UPLOADING', 'Uploading') + '…');
            self.upload (file, function (p) {
                status (label + lang ('UPLOADING', 'Uploading') + ' ' + Math.round (p * 100) + '%');
            }, function() {
                status (label + lang ('PROCESSING', 'Processing the video') + '…');
            }, function (err, m) {
                each (err, m, file);
                next();
            });
        };
        next();
    };

    // a file picker: done (files); accept: the types of the files, images and videos by default
    this.pick = function (multiple, done, accept) {
        var $in = $('<input type="file" hidden>').attr ('accept', accept || 'image/*,video/*');
        if (multiple)
            $in.attr ('multiple', 'multiple');
        $in.on ('change', function() {
            if (this.files && this.files.length)
                done (this.files);
            $in.remove();
        });
        $('body').append ($in);
        $in.trigger ('click');
    };

    // the images and videos of a drop or a paste (a screenshot in the clipboard is one), or null
    var filesOf = function (e) {
        var o = e.originalEvent || e,
            dt = o.dataTransfer || o.clipboardData, files = [];
        if (!dt)
            return null;
        if (dt.files && dt.files.length)
            files = $.makeArray (dt.files);
        else if (dt.items) // some browsers put what is pasted only in the items
            $.each ($.makeArray (dt.items), function (i, it) {
                var f = it.kind === 'file' && it.getAsFile ? it.getAsFile() : null;
                if (f)
                    files.push (f);
            });
        files = $.grep (files, function (f) { return /^(image|video)\//.test (f.type || ''); });
        return files.length ? files : null;
    };
    this.filesOf = filesOf;

    // the editor of a .media-upload button
    var editorOf = function ($btn) {
        var ref = $btn.attr ('data-refto');
        var $ta = ref ? $(ref) : $btn.closest ('form').find ('textarea').first();
        return $ta.length ? $ta.first() : null;
    };

    // uploads into the editor, as GitLab does: at the caret a placeholder for every file at once,
    // ![Uploading name… (n)](), that becomes the file's Markdown when it is ready (or goes away, the
    // error in the form's .error). The button says how it goes; the user can keep writing.
    var placeholders = 0;

    // whether text still holds the placeholder of an upload in progress, in any language:
    // ![<Uploading> name… (n)]()
    this.uploading = function (text) {
        return /!\[[^\]\n]*\u2026 \(\d+\)\]\(\)/.test (String (text));
    };

    var toEditor = function ($btn, $ta, files) {
        var label = $btn.data ('media-label') || $btn.text(),
            // where the form shows its errors (the templates' own): else an alert
            $err = $ta.closest ('form').find ('.error, #pmessage, #res, #errore').first(),
            showError = function (err) {
                if ($err.length)
                    $err.text (err);
                else
                    window.alert (err);
            },
            list = $.makeArray (files), marks = [];
        $btn.data ('media-label', label);
        $btn.data ('media-busy', ($btn.data ('media-busy') || 0) + 1).prop ('disabled', true);
        if ($err.length)
            $err.text ('');
        $.each (list, function (i, f) {
            // the name is the user's: no brackets nor newlines, that would break the Markdown
            var name = String (f.name || 'file').replace (/[\[\]()\r\n]/g, '').slice (0, 60) || 'file',
                mark = '![' + lang ('UPLOADING', 'Uploading') + ' ' + name + '… (' + (++placeholders) + ')]()';
            marks.push (mark);
            self.insert ($ta, mark);
        });
        var i = 0, replace = function (mark, text) {
            var v = $ta.val(), at = v.indexOf (mark);
            if (at < 0)
                return; // the user deleted it: nothing to put back
            var el = $ta[0], caret = el.selectionStart, end = at + mark.length;
            if (text === '') { // its paragraph too
                if (v.slice (end, end + 2) === '\n\n')
                    end += 2;
                else if (at >= 2 && v.slice (at - 2, at) === '\n\n')
                    at -= 2;
            }
            $ta.val (v.slice (0, at) + text + v.slice (end));
            // the caret stays where the user is
            if (typeof caret === 'number' && el.setSelectionRange) {
                var pos = caret > at ? caret + text.length - (end - at) : caret;
                el.setSelectionRange (pos, pos);
            }
            $ta.trigger ('input');
        };
        self.uploadAll (list, function (text) {
            $btn.text (text === '' ? label : text);
        }, function (err, m) {
            var mark = marks[i++];
            if (err) {
                showError (err);
                replace (mark, '');
            } else
                replace (mark, self.markdown (m));
        }, function() {
            var busy = $btn.data ('media-busy') - 1;
            $btn.data ('media-busy', busy);
            if (!busy)
                $btn.prop ('disabled', false).text (label);
        });
    };

    $(document).on ('click.nerdzmedia', '.media-upload', function (e) {
        e.preventDefault();
        var $btn = $(this);
        if ($btn.closest ('#media-manager').length)
            return self.pick (true, function (files) { manager.add (files); });
        var $ta = editorOf ($btn);
        if ($ta)
            self.pick (true, function (files) { toEditor ($btn, $ta, files); });
    });

    // files dropped on, or pasted in, an editor that has a .media-upload button
    $(document).on ('dragover.nerdzmedia', 'textarea', function (e) {
        var o = e.originalEvent;
        if (o && o.dataTransfer && $.inArray ('Files', $.makeArray (o.dataTransfer.types)) >= 0 && buttonOf ($(this)))
            e.preventDefault();
    }).on ('drop.nerdzmedia paste.nerdzmedia', 'textarea', function (e) {
        var files = filesOf (e), $btn = files ? buttonOf ($(this)) : null;
        if (!$btn)
            return;
        e.preventDefault();
        toEditor ($btn, $(this), files);
    });

    var buttonOf = function ($ta) {
        var $btn = $ta.closest ('form').find ('.media-upload').first();
        if (!$btn.length && $ta.attr ('id'))
            $btn = $('.media-upload[data-refto="#' + $ta.attr ('id') + '"]').first();
        return $btn.length ? $btn : null;
    };

    // the user's profile picture: done (error message or null, {url, sizes: {side: url}})
    this.setAvatar = function (file, progress, done) {
        self.token (function (t) {
            if (t && file.size > t.maxImage)
                return done (file.name + ': ' + lang ('MEDIA_TOO_LARGE', 'too large') + ' (max ' + Math.round (t.maxImage / 1048576) + ' MB)');
            self.request ('PUT', '/avatar', file, done, progress);
        });
    };

    this.removeAvatar = function (done) {
        self.request ('DELETE', '/avatar', null, done);
    };

    // which picture src shows, and its side: [name, side], or null. The pictures of the media host
    // are <name>.<side>.webp, the ones of Gravatar avatar/<hash>?…s=<side>
    var avatarOf = function (src) {
        var m = /\/([0-9A-Za-z]+)\.(\d+)\.webp$/.exec (src || '') || /\/avatar\/([0-9a-f]{32})\?.*\bs=(\d+)/.exec (src || '');
        return m ? [m[1], m[2]] : null;
    };

    // shows the new picture in $box, and in place of the old one wherever the page has it; the
    // default one is of many users: then only $box changes
    var showAvatar = function ($box, a) {
        var $img = $box.find ('img').first(), old = avatarOf ($img.attr ('src'));
        if (old && old[0] !== 'avatar')
            $('img').each (function() {
                var is = avatarOf ($(this).attr ('src'));
                if (is && is[0] === old[0] && a.sizes[is[1]])
                    $(this).attr ('src', a.sizes[is[1]]);
            });
        $img.attr ('src', a.url);
        $box.find ('.avatar-remove').prop ('hidden', a['default'] === true);
    };

    var avatarMenu = function ($box, open) {
        $box.find ('.avatar-menu').prop ('hidden', !open);
        $box.find ('.avatar-edit').attr ('aria-expanded', open ? 'true' : 'false');
    };

    $(document).on ('click.nerdzmedia', '.avatar-edit', function() {
        var $box = $(this).closest ('.avatar-box');
        avatarMenu ($box, $box.find ('.avatar-menu').prop ('hidden'));
    }).on ('click.nerdzmedia', '.avatar-upload, .avatar-remove', function() {
        var $box = $(this).closest ('.avatar-box'), $buttons = $box.find ('.avatar-upload, .avatar-remove');
        var status = function (text, error) {
            $box.find ('.avatar-status').toggleClass ('error', !!error).text (text);
        };
        var done = function (err, a) {
            $buttons.prop ('disabled', false);
            status (err || '', !!err);
            if (err)
                return;
            showAvatar ($box, a);
            if ($box.find ('.avatar-edit').length)
                avatarMenu ($box, false);
        };
        if ($(this).hasClass ('avatar-remove')) {
            if (!window.confirm (lang ('ARE_YOU_SURE', 'Are you sure?')))
                return;
            $buttons.prop ('disabled', true);
            return self.removeAvatar (done);
        }
        self.pick (false, function (files) {
            $buttons.prop ('disabled', true);
            status (lang ('UPLOADING', 'Uploading') + '…');
            self.setAvatar (files[0], function (p) {
                status (lang ('UPLOADING', 'Uploading') + ' ' + Math.round (p * 100) + '%');
            }, done);
        }, 'image/*');
    });

    // the page of the user's media
    var manager = new (function() {
        var m = this, $root = null, oldest = null;

        var size = function (b) {
            return b >= 1048576 ? (b / 1048576).toFixed (1) + ' MB' : Math.max (1, Math.round (b / 1024)) + ' KB';
        };
        var duration = function (s) {
            s = Math.round (s || 0);
            return Math.floor (s / 60) + ':' + ('0' + (s % 60)).slice (-2);
        };

        // the item of a file: built from the API's fields, never as HTML
        this.item = function (f) {
            var $li = $('<li class="media-item">').attr ('data-id', f.id).addClass ('media-' + f.type).addClass ('media-' + f.status),
                $thumb = $('<a class="media-thumb" target="_blank" rel="noopener">'),
                $meta = $('<div class="media-meta">'),
                $actions = $('<div class="media-actions">');
            if (f.status === 'ready') {
                $thumb.attr ('href', f.url).append ($('<img alt="" loading="lazy" width="200" height="200">').attr ('src', f.thumbnail));
                if (f.type === 'video')
                    $thumb.append ($('<span class="media-badge">').text (duration (f.duration)));
                $meta.append ($('<span>').text (f.width + '×' + f.height + ' · ' + size (f.size)));
                $actions.append ($('<button type="button" class="linkbtn media-copy">').text (lang ('COPY_LINK', 'Copy link')));
            } else {
                $thumb.append ($('<span class="media-state">').text (f.status === 'processing'
                    ? lang ('PROCESSING', 'Processing the video') + '…' : (f.error || lang ('ERROR', 'Error'))));
            }
            $meta.append ($('<time>').attr ('datetime', f.created_at).text (new Date (f.created_at).toLocaleString()));
            $actions.append ($('<button type="button" class="linkbtn media-delete">').text (lang ('DELETE', 'Delete')));
            return $li.data ('media', f).append ($thumb, $meta, $actions);
        };

        var status = function (text, error) {
            $root.find ('.media-status').first().toggleClass ('error', !!error).text (text);
        };
        var empty = function() {
            $root.find ('.media-empty').prop ('hidden', $root.find ('.media-item').length > 0);
        };

        this.more = function() {
            var $more = $root.find ('.media-more').prop ('disabled', true);
            self.list (oldest, function (err, files) {
                $more.prop ('disabled', false);
                if (err)
                    return status (err, true);
                var $grid = $root.find ('.media-grid');
                $.each (files, function (i, f) {
                    $grid.append (m.item (f));
                    if (f.status === 'processing')
                        m.watch (f.id);
                });
                if (files.length)
                    oldest = files[files.length - 1].id;
                $more.prop ('hidden', files.length < 24);
                empty();
            });
        };

        this.watch = function (id) {
            self.wait (id, function (err, f) {
                var $li = $root.find ('.media-item').filter (function() { return $(this).attr ('data-id') === id; });
                if ($li.length)
                    $li.replaceWith (f ? m.item (f) : m.item ($.extend ({}, $li.data ('media'), { status: 'failed', error: err })));
            });
        };

        this.add = function (files) {
            self.uploadAll (files, function (text) { status (text); }, function (err, f, file) {
                if (err)
                    return status (err, true);
                $root.find ('.media-grid').prepend (m.item (f));
                empty();
            });
        };

        this.start = function ($r) {
            $root = $r;
            $root.on ('click', '.media-more', function() { m.more(); });
            $root.on ('click', '.media-copy', function() {
                var f = $(this).closest ('.media-item').data ('media'), $b = $(this),
                    text = f.url;
                var done = function() {
                    $b.text (lang ('COPIED', 'Copied'));
                    setTimeout (function() { $b.text (lang ('COPY_LINK', 'Copy link')); }, 1500);
                };
                if (navigator.clipboard && navigator.clipboard.writeText)
                    navigator.clipboard.writeText (text).then (done, function() { window.prompt ('', text); });
                else
                    window.prompt ('', text);
            });
            $root.on ('click', '.media-delete', function() {
                var $li = $(this).closest ('.media-item');
                if (!window.confirm (lang ('ARE_YOU_SURE', 'Are you sure?')))
                    return;
                $li.addClass ('media-deleting');
                self.remove ($li.attr ('data-id'), function (err) {
                    $li.removeClass ('media-deleting');
                    if (err)
                        return status (err, true);
                    $li.remove();
                    empty();
                });
            });
            $root.on ('dragover', function (e) {
                var o = e.originalEvent;
                if (o && o.dataTransfer && $.inArray ('Files', $.makeArray (o.dataTransfer.types)) >= 0) {
                    e.preventDefault();
                    $root.addClass ('media-dragging');
                }
            }).on ('dragleave drop', function() {
                $root.removeClass ('media-dragging');
            }).on ('drop', function (e) {
                var files = filesOf (e);
                if (files) {
                    e.preventDefault();
                    m.add (files);
                }
            });
            m.more();
        };
    })();

    $(function() {
        var $root = $('#media-manager');
        if ($root.length)
            manager.start ($root);
    });
})();

/*
 * The reactions to the posts, the comments and the private messages. The site writes them (Reactions::bar, {$reactions_n}
 * in the templates): .reactions holds a button .reaction for each, that adds or removes the user's,
 * and .reaction-add, that opens the picker, .reaction-picker, made here. The templates only style them.
 *
 * The list of the picker and its strings come from pages/common/reactions.json.php. The custom
 * reactions are uploaded to the media host, as the images of the messages (N.media).
 */
N.reactions = new (function() {
    // data: what the picker shows, loaded once for the page; $bar: the reactions it is open for
    var self = this, data = null, $picker = null, $bar = null;

    var request = function ($b, params, done) {
        N.json[$b.attr ('data-type')].post ('reactions.json.php',
            $.extend ({ id: $b.attr ('data-id'), comment: $b.attr ('data-comment') || '' }, params), done);
    };

    // adds or removes the user's reaction name, and shows the new ones in place of $b
    var react = function ($b, name, add) {
        if ($b.data ('busy'))
            return;
        $b.data ('busy', true);
        request ($b, { action: add ? 'add' : 'remove', name: name }, function (d) {
            $b.data ('busy', false);
            if (!d || d.status !== 'ok')
                return window.alert ((d && d.message) || N.media.lang ('ERROR', 'Error'));
            // the focus stays where the user is
            var focused = $.contains ($b[0], document.activeElement), $new = $(d.message);
            $b.replaceWith ($new);
            if (focused) {
                var $same = $new.find ('.reaction').filter (function() { return $(this).attr ('data-name') === name; });
                ($same.length ? $same : $new.find ('.reaction-add')).trigger ('focus');
            }
        });
    };

    this.close = function (refocus) {
        if (!$picker)
            return;
        $picker.remove();
        $picker = null;
        if (refocus && $bar)
            $bar.find ('.reaction-add').trigger ('focus');
        $bar = null;
    };

    // the picker under its button, or above it when there is no room, inside the window
    var place = function() {
        var b = $bar.find ('.reaction-add')[0].getBoundingClientRect(), w = $picker.outerWidth(), h = $picker.outerHeight(),
            top = b.bottom + 6 + h > window.innerHeight && b.top - 6 - h > 0 ? b.top - 6 - h : b.bottom + 6,
            left = Math.max (8, Math.min (b.left, document.documentElement.clientWidth - w - 8));
        $picker.css ({ top: top + window.pageYOffset, left: left + window.pageXOffset });
    };

    // the reactions whose name contains what is searched
    var fill = function() {
        var q = $.trim ($picker.find ('.reaction-search').val()).toLowerCase().replace (/^:|:$/g, ''),
            $grid = $picker.find ('.reaction-grid').empty(),
            found = $.grep (data.list, function (r) { return r.name.indexOf (q) >= 0; });
        $.each (found, function (i, r) {
            // still until the user is on it: there may be hundreds
            var $img = $('<img height="22" loading="lazy">').attr ({ src: r.still, alt: ':' + r.name + ':', 'data-still': r.still, 'data-url': r.url }),
                $item = $('<div class="reaction-item">').append (
                    $('<button type="button" class="reaction-choose">').attr ({ 'data-name': r.name, title: ':' + r.name + ':' }).append ($img));
            if (r.mine)
                $item.append ($('<button type="button" class="reaction-delete">&times;</button>')
                    .attr ({ 'data-name': r.name, title: data.strings['delete'].split ('?')[0] + '?', 'aria-label': data.strings['delete'] + ' :' + r.name + ':' }));
            $grid.append ($item);
        });
        if (!found.length)
            $grid.append ($('<p class="reaction-none">').text (data.strings.none));
    };

    var show = function() {
        $picker = $('<div class="reaction-picker" role="dialog">').attr ('aria-label', data.strings.add).append (
            $('<input type="search" class="reaction-search" autocomplete="off">').attr ({ placeholder: data.strings.search, 'aria-label': data.strings.search }),
            $('<div class="reaction-grid">'));
        if (data.upload)
            $picker.append ($('<button type="button" class="reaction-upload">').text (data.strings.upload));
        else if (data.hint)
            $picker.append ($('<p class="reaction-hint">').text (data.hint));
        $picker.append ($('<p class="reaction-status" role="status">'));
        $('body').append ($picker);
        fill();
        place();
        $picker.find ('.reaction-search')[0].focus ({ preventScroll: true });
    };

    // done, once data is there, or failed with the answer
    var load = function (done, failed) {
        if (data)
            return done();
        N.json.profile.post ('reactions.json.php', { action: 'picker' }, function (d) {
            if (!d || d.status !== 'ok')
                return failed (d);
            data = d.message;
            done();
        });
    };

    /*
     * The reactions whose name contains query, the ones that start with it first: what completes
     * :name in a message ({name, url, still}). None when they can't be read.
     */
    this.find = function (query, done) {
        query = String (query).toLowerCase();
        load (function() {
            var at = function (r) { return r.name.indexOf (query); };
            done ($.grep (data.list, function (r) { return at (r) === 0; })
                .concat ($.grep (data.list, function (r) { return at (r) > 0; })));
        }, function() { done ([]); });
    };

    /* The settings of At.js that complete :name in a textarea. Two letters at least: :p is a smile. */
    this.atwho = {
        at: ':',
        displayTpl: '<li data-value=":${name}:"><img class="reaction-inline" src="${still}" alt=""> ${name}</li>',
        insertTpl: ':${name}:',
        callbacks: {
            matcher: function (flag, text) {
                var m = /(?:^|[^\w:]|:[a-z0-9_]{2,32}:):([a-z0-9_]{2,32})$/i.exec (text);
                return m ? m[1] : null;
            },
            sorter: function (query, items) { return items; },
            remoteFilter: function (query, done) { self.find (query, done); }
        }
    };

    this.open = function ($b) {
        self.close();
        $bar = $b;
        load (function() {
            // still the one the user asked for, and still in the page
            if ($bar === $b && !$picker && $.contains (document.documentElement, $b[0]))
                show();
        }, function (d) {
            window.alert ((d && d.message) || N.media.lang ('ERROR', 'Error'));
        });
    };

    var status = function (text, error) {
        if ($picker)
            $picker.find ('.reaction-status').toggleClass ('error', !!error).text (text);
    };

    // a new custom reaction: a file, then its name (proposed from the one of the file)
    var upload = function() {
        N.media.pick (false, function (files) {
            var file = files[0],
                name = window.prompt (data.strings.name, String (file.name || '').replace (/\.[^.]*$/, '').toLowerCase()
                    .replace (/[^a-z0-9_]+/g, '_').replace (/^_+|_+$/g, '').slice (0, 32));
            if (name === null)
                return;
            name = $.trim (name).toLowerCase();
            if (!/^[a-z0-9_]{2,32}$/.test (name))
                return status (data.strings.name_invalid, true);
            if (file.size > 8 * 1048576)
                return status (N.media.lang ('MEDIA_TOO_LARGE', 'too large') + ' (max 8 MB)', true);
            var $button = $picker ? $picker.find ('.reaction-upload').prop ('disabled', true) : $(),
                uploading = N.media.lang ('UPLOADING', 'Uploading');
            status (uploading + '…');
            N.media.request ('PUT', '/reactions/' + name, file, function (err, r) {
                $button.prop ('disabled', false);
                if (err)
                    return status (err, true);
                data.list.push ({ name: r.name, url: r.url, still: r.still, mine: true });
                status ('');
                if ($picker) {
                    $picker.find ('.reaction-search').val (r.name);
                    fill();
                }
            }, function (p) { status (uploading + ' ' + Math.round (p * 100) + '%'); });
        }, 'image/*');
    };

    var remove = function (name) {
        if (!window.confirm (data.strings['delete'] + ' :' + name + ':'))
            return;
        N.media.request ('DELETE', '/reactions/' + name, null, function (err) {
            if (err)
                return status (err, true);
            data.list = $.grep (data.list, function (r) { return r.name !== name; });
            // its files are gone: it leaves the messages of the page as well
            $('.reaction').filter (function() { return $(this).attr ('data-name') === name; }).remove();
            if ($picker)
                fill();
        });
    };

    var animate = function (e) {
        var $img = $(this).find ('img'),
            on = (e.type === 'mouseenter' || e.type === 'focusin') &&
                !(window.matchMedia && window.matchMedia ('(prefers-reduced-motion: reduce)').matches);
        $img.attr ('src', $img.attr (on ? 'data-url' : 'data-still'));
    };

    $(document).on ('click.nerdzreactions', '.reaction', function() {
        react ($(this).closest ('.reactions'), $(this).attr ('data-name'), !$(this).hasClass ('mine'));
    }).on ('click.nerdzreactions', '.reaction-add', function() {
        var $b = $(this).closest ('.reactions');
        if ($picker && $bar[0] === $b[0])
            return self.close (true);
        self.open ($b);
    }).on ('click.nerdzreactions', '.reaction-choose', function() {
        var $b = $bar;
        self.close (true);
        react ($b, $(this).attr ('data-name'), true);
    }).on ('click.nerdzreactions', '.reaction-upload', upload)
    .on ('click.nerdzreactions', '.reaction-delete', function() {
        remove ($(this).attr ('data-name'));
    }).on ('input.nerdzreactions', '.reaction-search', fill)
    .on ('mouseenter.nerdzreactions mouseleave.nerdzreactions focusin.nerdzreactions focusout.nerdzreactions', '.reaction-choose', animate)
    .on ('mousedown.nerdzreactions', function (e) {
        // a click elsewhere closes it; on its button, the click above does
        if ($picker && !$(e.target).closest ('.reaction-picker, .reaction-add').length)
            self.close();
    }).on ('keydown.nerdzreactions', function (e) {
        if (e.which === 27 && $picker)
            self.close (true);
    });
})();

/*
 * Who voted a post or a comment: a dialog, .votes-dialog, that .thumbs-counter opens in the lists
 * of the templates (next to the .nerdz_thumbs of the message). A page of a post opened with
 * ?votes=post, or ?votes=c<hcid> for one of its comments, opens it too: the notifications of the
 * votes lead there. The templates only style it.
 */
N.votes = new (function() {
    var $dialog = null;

    // type: profile or project
    this.open = function (type, id, comment) {
        var what = { id: id, comment: comment ? 1 : '' };
        N.json[type].post ('votes.json.php', what, function (d) {
            if (!d || d.status !== 'ok')
                return window.alert ((d && d.message) || N.media.lang ('ERROR', 'Error'));
            var v = d.message, $list = $('<ul>'), next = null, loading = false;
            var add = function (page) {
                $.each (page.list, function (i, voter) {
                    $list.append ($('<li>').append (
                        $('<a>').attr ('href', voter.link).append (
                            $('<img alt="" width="24" height="24" loading="lazy">').attr ('src', voter.avatar),
                            document.createTextNode (voter.username)),
                        $('<b>').addClass (voter.vote > 0 ? 'up' : 'down').text (voter.vote > 0 ? '+1' : '-1')));
                });
                next = page.next;
            };
            if ($dialog)
                $dialog.remove();
            add (v);
            var $me = $dialog = $('<dialog class="votes-dialog">').attr ('aria-label', v.title).append (
                $('<div class="votes-head">').append (
                    $('<strong>').text (v.title + (v.count ? ' (' + v.count + ')' : '')),
                    $('<button type="button" class="votes-close">&times;</button>').attr ('aria-label', v.close)),
                v.list.length ? $list : $('<p>').text (v.none));
            // the next voters, when the end of the list is near
            var more = function() {
                var el = $me[0];
                if (!next || loading || !el.open || el.scrollTop + el.clientHeight < el.scrollHeight - 200)
                    return;
                loading = true;
                N.json[type].post ('votes.json.php', $.extend ({ after: next }, what), function (d) {
                    loading = false;
                    // an error: tried again at the next scroll
                    if (d && d.status === 'ok') {
                        add (d.message);
                        more();
                    }
                }).fail (function() { loading = false; });
            };
            $('body').append ($me);
            $me.on ('click', function (e) {
                // outside of it (its backdrop), or its button
                if (e.target === this || $(e.target).hasClass ('votes-close'))
                    this.close();
            }).on ('close', function() { $(this).remove(); }).on ('scroll', more);
            $me[0].showModal();
            more();
        });
    };

    var self = this;
    $(document).on ('click.nerdzvotes', '.thumbs-counter', function() {
        var $box = $(this).siblings ('.nerdz_thumbs'), type = $(this).closest ('div[id^="post"][data-type]').attr ('data-type');
        if (!$box.hasClass ('pm') && (type === 'profile' || type === 'project'))
            self.open (type, $box.attr ('data-refto'), $box.hasClass ('comment'));
    });

    $(function() {
        var m = /[?&]votes=(post|c(\d+))(?:&|$)/.exec (window.location.search), $post = $('div[id^="post"][data-type][data-hpid]').first();
        if (!m || !$post.length)
            return;
        self.open ($post.attr ('data-type'), m[2] || $post.attr ('data-hpid'), !!m[2]);
        // once: not again when the page is reloaded, or its address copied
        if (window.history.replaceState)
            window.history.replaceState (null, '', window.location.pathname + window.location.hash);
    });
})();

/*
 * The votes of the private messages: the ones of the posts and the comments are of the templates,
 * in their lists. The markup is the same, a .nerdz_thumbs with the .vote in it, after the
 * .thumbs-counter: with the class pm, and the message in data-refto.
 */
$(document).on ('click.nerdzpmvotes', '.nerdz_thumbs.pm .vote', function() {
    var $vote = $(this), $box = $vote.parent(), $counter = $box.siblings ('.thumbs-counter'), voted = $vote.hasClass ('voted');
    if ($box.data ('busy'))
        return;
    $box.data ('busy', true);
    N.json.pm.thumbs ({ pmid: $box.attr ('data-refto'), thumb: voted ? 0 : ($vote.hasClass ('up') ? 1 : -1) }, function (d) {
        var votes = parseInt (d && d.message, 10);
        $box.data ('busy', false);
        if (!d || d.status !== 'thumbs' || isNaN (votes))
            return window.alert ((d && d.message) || N.media.lang ('ERROR', 'Error'));
        $box.children ('.voted').removeClass ('voted');
        $vote.toggleClass ('voted', !voted);
        $counter.toggleClass ('nerdz_thumbsNumPos', votes > 0).toggleClass ('nerdz_thumbsNumNeg', votes < 0)
            .text ((votes > 0 ? '+' : '') + votes);
    });
});
