#include "runtime.h"

static zend_object_handlers metal_handlers;

static zend_object *metal_create_object(zend_class_entry *ce)
{
	metal_object *intern = zend_object_alloc(sizeof(metal_object), ce);

	zend_object_std_init(&intern->std, ce);
	object_properties_init(&intern->std, ce);
	intern->std.handlers = &metal_handlers;

	return &intern->std;
}

static void metal_free_object(zend_object *object)
{
	metal_object *intern = metal_object_from(object);

	if (intern->ptr != nil) {
		zend_hash_index_del(&METAL_G(boxes), (zend_ulong) (uintptr_t) intern->ptr);

		@autoreleasepool {
			[intern->ptr release];
		}

		intern->ptr = nil;
	}

	zend_object_std_dtor(object);
}

void metal_object_setup(zend_class_entry *ce)
{
	static bool handlers_ready = false;

	if (!handlers_ready) {
		memcpy(&metal_handlers, zend_get_std_object_handlers(), sizeof(zend_object_handlers));
		metal_handlers.offset = XtOffsetOf(metal_object, std);
		metal_handlers.free_obj = metal_free_object;
		metal_handlers.clone_obj = NULL;
		metal_handlers.compare = zend_objects_not_comparable;
		handlers_ready = true;
	}

	ce->create_object = metal_create_object;
	ce->default_object_handlers = &metal_handlers;
	ce->ce_flags |= ZEND_ACC_NOT_SERIALIZABLE | ZEND_ACC_FINAL;
}

static bool metal_box_existing(zval *rv, id obj)
{
	zend_object *existing = zend_hash_index_find_ptr(&METAL_G(boxes), (zend_ulong) (uintptr_t) obj);

	if (existing == NULL) {
		return false;
	}

	ZVAL_OBJ_COPY(rv, existing);
	return true;
}

static void metal_box_new(zval *rv, id retained, zend_class_entry *ce)
{
	object_init_ex(rv, ce);
	metal_object_from(Z_OBJ_P(rv))->ptr = retained;
	zend_hash_index_add_new_ptr(&METAL_G(boxes), (zend_ulong) (uintptr_t) retained, Z_OBJ_P(rv));
}

void metal_box(zval *rv, id obj, zend_class_entry *ce)
{
	if (obj == nil) {
		ZVAL_NULL(rv);
		return;
	}

	if (metal_box_existing(rv, obj)) {
		return;
	}

	metal_box_new(rv, [obj retain], ce);
}

void metal_box_owned(zval *rv, id obj, zend_class_entry *ce)
{
	if (obj == nil) {
		ZVAL_NULL(rv);
		return;
	}

	if (metal_box_existing(rv, obj)) {
		@autoreleasepool {
			[obj release];
		}
		return;
	}

	metal_box_new(rv, obj, ce);
}

void metal_from_pointer(INTERNAL_FUNCTION_PARAMETERS)
{
	zend_long pointer;

	ZEND_PARSE_PARAMETERS_START(1, 1)
		Z_PARAM_LONG(pointer)
	ZEND_PARSE_PARAMETERS_END();

	/* The address is trusted to hold the class's native object; 0 is nil, which boxes as null. */
	METAL_BEGIN
		metal_box(return_value, (id) (uintptr_t) pointer, zend_get_called_scope(execute_data));
	METAL_END
}

#ifdef METAL_PROBES
bool metal_probe_off(const char *id)
{
	const char *off = getenv("METAL_PROBE_OFF");

	return off != NULL && strcmp(off, id) == 0;
}
#endif

/*
 * The NSError is copied into an array, not handed out by address: Metal's
 * errors are autoreleased, so an address would outlive the object.
 */
void metal_nserror_new(zval *rv, NSError *error)
{
	if (error == nil) {
		ZVAL_NULL(rv);
		return;
	}

	array_init_size(rv, 3);
	add_assoc_string(rv, "domain", (char *) ([[error domain] UTF8String] ?: ""));
	add_assoc_long(rv, "code", (zend_long) [error code]);
	add_assoc_string(rv, "localizedDescription", (char *) ([[error localizedDescription] UTF8String] ?: ""));
}

void metal_nserror_out(zval *ref, NSError *error)
{
	if (ref == NULL) {
		return;
	}

	zval value;

	metal_nserror_new(&value, error);
	ZEND_TRY_ASSIGN_REF_TMP(ref, &value);
}

void metal_cgsize_new(zval *rv, CGSize size)
{
	array_init_size(rv, 2);
	add_next_index_double(rv, size.width);
	add_next_index_double(rv, size.height);
}

bool metal_cgsize_from(HashTable *array, uint32_t arg_num, CGSize *out)
{
	zval *width = zend_hash_index_find(array, 0);
	zval *height = zend_hash_index_find(array, 1);

	if (zend_hash_num_elements(array) != 2 || width == NULL || height == NULL
		|| (Z_TYPE_P(width) != IS_LONG && Z_TYPE_P(width) != IS_DOUBLE)
		|| (Z_TYPE_P(height) != IS_LONG && Z_TYPE_P(height) != IS_DOUBLE)) {
		zend_argument_value_error(arg_num, "must be [width, height]");
		return false;
	}

	*out = CGSizeMake(zval_get_double(width), zval_get_double(height));
	return true;
}

/* Only an address a CF API answered is trusted; the type is checked so a CGColor is not read as a CGColorSpace. */
bool metal_cf_from_address(zend_long address, CFTypeID type_id, uint32_t arg_num, CFTypeRef *out)
{
	CFTypeRef ref = (CFTypeRef) (uintptr_t) address;

	if (ref != NULL && CFGetTypeID(ref) != type_id) {
		zend_argument_type_error(arg_num, "must be the address of a %s, or 0",
			[(NSString *) [(id) CFCopyTypeIDDescription(type_id) autorelease] UTF8String]);
		return false;
	}

	*out = ref;
	return true;
}

void metal_throw_nsexception(NSException *exception)
{
	if (EG(exception) != NULL) {
		return;
	}

	zend_throw_exception_ex(metal_ce_MetalException, 0, "%s: %s",
		[[exception name] UTF8String] ?: "NSException",
		[[exception reason] UTF8String] ?: "(no reason)");
}

NSString *metal_nsstring(zend_string *str)
{
	return [[[NSString alloc] initWithBytes:ZSTR_VAL(str) length:ZSTR_LEN(str) encoding:NSUTF8StringEncoding] autorelease];
}

bool metal_resolve_bytes(zend_string *bytes, zend_long address, size_t need, uint32_t arg_num, const char *short_format, const void **out)
{
	if (bytes != NULL) {
		if (!METAL_PROBE_OFF("metal-bytes-length") && (ZSTR_LEN(bytes) < need)) {
			zend_argument_value_error(arg_num, short_format, need, ZSTR_LEN(bytes)); /* binding:metal-bytes-length */
			return false;
		}

		*out = ZSTR_VAL(bytes);
		return true;
	}

	if (!METAL_PROBE_OFF("metal-null-address") && (address == 0)) {
		zend_argument_value_error(arg_num, "must not be a null address"); /* binding:metal-null-address */
		return false;
	}

	*out = (const void *) (uintptr_t) address;
	return true;
}

zend_long metal_enum_or_long(zval *value)
{
	if (Z_TYPE_P(value) == IS_OBJECT) {
		return Z_LVAL_P(zend_enum_fetch_case_value(Z_OBJ_P(value)));
	}

	return Z_LVAL_P(value);
}

void metal_return_enum(zval *rv, zend_class_entry *ce, zend_long value)
{
	zend_object *case_obj = NULL;

	if (zend_enum_get_case_by_value(&case_obj, ce, value, NULL, true) == SUCCESS && case_obj != NULL) {
		ZVAL_OBJ_COPY(rv, case_obj);
		return;
	}

	ZVAL_LONG(rv, value);
}
