<style>
    #uni_modal .modal-content>.modal-footer,#uni_modal .modal-content>.modal-header{
        display:none;
    }
</style>
<div class="container-fluid">
    
    <div class="row">
    <h3 class="float-right">
        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true">&times;</span>
        </button>
    </h3>
        <div class="col-lg-12">
            <h3 class="text-center">Login</h3>
            <hr>
            <form action="" id="login-form">
                <div class="form-group">
                    <label for="" class="control-label">Email</label>
                    <input type="email" class="form-control form" name="email" placeholder="cblake@gmail.com" required>
                </div>
                <div class="form-group">
                    <label for="" class="control-label">Password</label>
                    <div class="input-group">
                        <input type="password" class="form-control form" id="client-login-pass" name="password" placeholder="Enter password" required>
                        <div class="input-group-append">
                            <button class="btn btn-outline-secondary" type="button" id="toggle-client-pass" title="Show/Hide Password"><i class="fa fa-eye"></i></button>
                        </div>
                    </div>
                </div>
                <div class="form-group d-flex justify-content-between align-items-center">
                    <div>
                        <a href="javascript:void(0)" id="create_account">Create Account</a>
                        <span class="mx-1 text-muted">|</span>
                        <a href="javascript:void(0)" id="fill-demo-client" class="text-info">Fill Demo</a>
                    </div>
                    <button class="btn btn-primary btn-flat">Login</button>
                </div>
                <div class="text-center border-top pt-2 mt-2">
                    <small class="text-muted">Admin Login? <a href="admin/login.php">Go to Admin Panel</a></small>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
    $(function(){
        $('#toggle-client-pass').click(function(){
            var $inp = $('#client-login-pass');
            var isPwd = $inp.attr('type') === 'password';
            $inp.attr('type', isPwd ? 'text' : 'password');
            $(this).find('i').toggleClass('fa-eye fa-eye-slash');
        })
        $('#fill-demo-client').click(function(){
            $('#login-form [name="email"]').val('cblake@gmail.com');
            $('#login-form [name="password"]').val('cblake');
        })
        $('#create_account').click(function(){
            uni_modal("","registration.php","mid-large")
        })
        $('#login-form').submit(function(e){
            e.preventDefault();
            start_loader()
            if($('.err-msg').length > 0)
                $('.err-msg').remove();
            $.ajax({
                url:_base_url_+"classes/Login.php?f=login_user",
                method:"POST",
                data:$(this).serialize(),
                dataType:"json",
                error:err=>{
                    console.log(err)
                    alert_toast("an error occured",'error')
                    end_loader()
                },
                success:function(resp){
                    if(typeof resp == 'object' && resp.status == 'success'){
                        alert_toast("Login Successfully",'success')
                        setTimeout(function(){
                            location.reload()
                        },1200)
                    }else if(resp.status == 'incorrect'){
                        var _err_el = $('<div>')
                            _err_el.addClass("alert alert-danger err-msg").text("Incorrect Email or Password.")
                        $('#login-form').prepend(_err_el)
                        end_loader()
                        
                    }else{
                        console.log(resp)
                        alert_toast("an error occured",'error')
                        end_loader()
                    }
                }
            })
        })
    })
</script>
