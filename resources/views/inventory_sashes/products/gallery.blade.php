@include('inventory_sashes.products.carousel', ['editing' => false])
<form method="post" enctype="multipart/form-data" action="{{ route('inventory-sashes.products.media', $product) }}">
    @csrf
    <label>صور أو فيديوهات<input class="form-control" type="file" name="files[]" accept="image/jpeg,image/png,image/webp,video/mp4,video/webm" multiple required></label>
    <button class="btn btn-outline-primary">رفع للمعرض</button>
</form>
