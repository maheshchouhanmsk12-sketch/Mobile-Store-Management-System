<?php 
$title = "";
$sub_title = "";
$catId = isset($_GET['c']) ? msms_resolve_md5_id($conn, 'categories', $_GET['c']) : null;
$subId = isset($_GET['s']) ? msms_resolve_md5_id($conn, 'sub_categories', $_GET['s']) : null;
if($catId !== null && $subId !== null){
    $cat_qry = $conn->query("SELECT * FROM categories where id = '{$catId}'");
    if($cat_qry && $cat_qry->num_rows > 0){
        $result =$cat_qry->fetch_assoc();
        $title = $result['category'];
        $cat_description = $result['description'];
    }
    $sub_cat_qry = $conn->query("SELECT * FROM sub_categories where id = '{$subId}'");
    if($sub_cat_qry && $sub_cat_qry->num_rows > 0){
        $result =$sub_cat_qry->fetch_assoc();
        $sub_title = $result['sub_category'];
        $sub_cat_description = $result['description'];
    }
}
elseif($catId !== null){
    $cat_qry = $conn->query("SELECT * FROM categories where id = '{$catId}'");
    if($cat_qry && $cat_qry->num_rows > 0){
        $result =$cat_qry->fetch_assoc();
        $title = $result['category'];
        $cat_description = $result['description'];
    }
}
elseif($subId !== null){
    $sub_cat_qry = $conn->query("SELECT * FROM sub_categories where id = '{$subId}'");
    if($sub_cat_qry && $sub_cat_qry->num_rows > 0){
        $result =$sub_cat_qry->fetch_assoc();
        $sub_title = $result['sub_category'];
        $sub_cat_description = $result['description'];
    }
}
?>
<!-- Header-->
<header class="bg-dark py-5" id="main-header">
    <div class="container px-4 px-lg-5 my-5">
        <div class="text-center text-white">
            <h1 class="display-4 fw-bolder"><?php echo $title ?></h1>
            <p class="lead fw-normal text-white-50 mb-0"><?php echo $sub_title ?></p>
        </div>
    </div>
</header>
<!-- Section-->
<section class="py-5">
    <div class="container-fluid row">
        <?php if(isset($_GET['c'])): ?>
        <div class="col-md-3 border-right mb-2 pb-3">
            <h3><b>Sub Categories</b></h3>
            <div class="list-group">
                <a href="./?p=products&c=<?php echo $_GET['c'] ?>" class="list-group-item <?php echo !isset($_GET['s']) ? "active" : "" ?>">All</a>
                <?php 
                $sub_cat = $conn->query("SELECT * FROM `sub_categories` where parent_id = '".(int)($catId ?? 0)."' ");
                while($sub_cat && $row = $sub_cat->fetch_assoc()):
                ?>
                    <a href="./?p=products&c=<?php echo $_GET['c'] ?>&s=<?php echo md5($row['id']) ?>" class="list-group-item  <?php echo isset($_GET['s']) && $_GET['s'] == md5($row['id']) ? "active" : "" ?>"><?php echo $row['sub_category'] ?></a>
                <?php endwhile; ?>
            </div>
            <hr>
        </div>
        <?php endif; ?>
        <div class="<?php echo isset($_GET['c'])? 'col-md-9': 'col-lg-10 offset-md-1' ?>">
            <div class="container-fluid p-0">
                <?php if(isset($_GET['search'])): ?>
                    <h4 class="text-center py-5"><b>Search Results for '<?php echo $_GET['search'] ?>'</b></h4>
                <?php endif; ?>
            <div class="row gx-2 gx-lg-2 row-cols-1 row-cols-md-3 row-cols-xl-4">
                    
                    <?php 
                        $whereData = "";
                        if(isset($_GET['search'])){
                            $searchEsc = $conn->real_escape_string($_GET['search']);
                            $whereData = " and (p.name LIKE '%{$searchEsc}%' or b.name LIKE '%{$searchEsc}%' or p.specs LIKE '%{$searchEsc}%')";
                        }elseif(isset($_GET['c']) && isset($_GET['s']))
                            $whereData = " and (category_id = '".(int)($catId ?? 0)."' and sub_category_id = '".(int)($subId ?? 0)."')";
                        elseif(isset($_GET['c']) && !isset($_GET['s']))
                            $whereData = " and category_id = '".(int)($catId ?? 0)."' ";
                        elseif(isset($_GET['s']) && !isset($_GET['c']))
                            $whereData = " and sub_category_id = '".(int)($subId ?? 0)."' ";
                        $products = $conn->query("SELECT p.*,b.name as bname FROM `products` p inner join brands b on p.brand_id = b.id where p.status = 1 {$whereData} order by rand() ");
                        while($row = $products->fetch_assoc()):
                            $upload_path = base_app.'/uploads/product_'.$row['id'];
                            $img = "";
                            if(is_dir($upload_path)){
                                $fileO = scandir($upload_path);
                                if(isset($fileO[2]))
                                    $img = "uploads/product_".$row['id']."/".$fileO[2];
                                // var_dump($fileO);
                            }
                            foreach($row as $k=> $v){
                                $row[$k] = trim(stripslashes($v));
                            }
                            $inventory = $conn->query("SELECT * FROM inventory where product_id = ".$row['id']);
                            $inv = array();
                            while($ir = $inventory->fetch_assoc()){
                                $inv[] = number_format($ir['price']);
                            }
                    ?>
                    <div class="col-md-12 mb-5">
                        <a class="card product-item text-dark" href=".?p=view_product&id=<?php echo md5($row['id']) ?>">
                            <!-- Product image-->
                            <img class="card-img-top w-100" src="<?php echo validate_image($img) ?>" loading="lazy" alt="..." />
                            <!-- Product details-->
                            <div class="card-body p-4">
                                <div class="">
                                    <!-- Product name-->
                                    <h5 class="fw-bolder"><?php echo $row['name'] ?></h5>
                                    <!-- Product price-->
                                    <?php foreach($inv as $k=> $v): ?>
                                        <span><b>Price: </b><?php echo $v ?></span>
                                    <?php endforeach; ?>
                                </div>
                                <p class="m-0"><small>Brand: <?php echo $row['bname'] ?></small></p>
                            </div>
                        </a>
                    </div>
                    <?php endwhile; ?>
                    <?php 
                        if($products->num_rows <= 0){
                            echo "<h4 class='text-center'><b>No Product Listed.</b></h4>";
                        }
                    ?>
                </div>
            </div>
        </div>
    </div>
</section>